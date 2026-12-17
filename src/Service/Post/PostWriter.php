<?php

namespace ErnestDefoe\SocialGroups\Service\Post;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Access\GroupAccess;
use ErnestDefoe\SocialGroups\Model\Scope\HidesUnpublishedArticles;
use ErnestDefoe\SocialGroups\Model\SgPoll;
use ErnestDefoe\SocialGroups\Model\SgPollOption;
use ErnestDefoe\SocialGroups\Model\SgPollVote;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Model\SocialGroupDiscussion;
use ErnestDefoe\SocialGroups\Model\SocialGroupJoinRequest;
use ErnestDefoe\SocialGroups\Model\SocialGroupMember;
use ErnestDefoe\SocialGroups\Model\SocialGroupPost;
use ErnestDefoe\SocialGroups\Model\SocialGroupPostReaction;
use ErnestDefoe\SocialGroups\Model\SocialGroupUserPrimary;
use ErnestDefoe\SocialGroups\Service\Discussion\DiscussionCreator;
use ErnestDefoe\SocialGroups\Support\LinkPreviewSanitizer;
use Flarum\Formatter\Formatter;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tobyz\JsonApiServer\Exception\BadRequestException;

/**
 * Replying and editing: the posting gate, the checks on what was written, and
 * the thread's counters.
 */
class PostWriter
{
    public function __construct(
        protected GroupAccess $access,
        protected Formatter $formatter,
        protected TranslatorInterface $translator,
    ) {
    }

    /**
     * Replies nest one level: answering a reply attaches to its parent.
     *
     * @param array<string, mixed> $attributes
     */
    public function prepareReply(SocialGroupPost $post, User $actor, array $attributes): SocialGroupDiscussion
    {
        $content = $this->content($attributes['content'] ?? '', 'post_required_fields');

        $discussion = SocialGroupDiscussion::query()->with('group')->find((int) ($attributes['discussionId'] ?? 0));
        if ($discussion === null || $discussion->group === null) {
            throw new BadRequestException($this->trans('discussion_not_found'));
        }
        if ($discussion->is_locked || ! $this->access->canPost($actor, $discussion->group)) {
            throw new PermissionDeniedException();
        }

        $parentId = (int) ($attributes['parentPostId'] ?? 0);
        if ($parentId > 0) {
            $parent = SocialGroupPost::query()->where('discussion_id', $discussion->id)->find($parentId);
            if ($parent === null) {
                throw new BadRequestException($this->trans('parent_post_not_found'));
            }
            $parentId = (int) ($parent->parent_post_id ?? $parent->id);
        }

        $post->discussion_id = $discussion->id;
        $post->group_id = $discussion->group_id;
        $post->user_id = $actor->id;
        $post->content = $content;
        $post->content_parsed = $this->formatter->parse($content);
        $post->parent_post_id = $parentId > 0 ? $parentId : null;
        $post->link_preview = is_array($attributes['linkPreview'] ?? null) ? LinkPreviewSanitizer::sanitize($attributes['linkPreview']) : null;
        $post->_sgDiscussionRef = $discussion;

        return $discussion;
    }

    public function replied(SocialGroupDiscussion $discussion, User $actor): void
    {
        $discussion->increment('comment_count', 1, [
            'last_posted_at' => Carbon::now(),
            'last_posted_user_id' => $actor->id,
        ]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function edit(SocialGroupPost $post, array $attributes): void
    {
        if (! array_key_exists('content', $attributes)) {
            return;
        }

        $post->content = $this->content($attributes['content'], 'content_empty');
        $post->content_parsed = $this->formatter->parse($post->content);
    }

    /**
     * A post's replies go with it, and their reactions. Deleted here rather
     * than left to foreign keys, which SQLite does not enforce by default.
     *
     * @return int how many replies went
     */
    public function deleteReplies(SocialGroupPost $post): int
    {
        $ids = SocialGroupPost::query()->withoutGlobalScope(HidesUnpublishedArticles::class)->where('parent_post_id', $post->id)->pluck('id')->all();
        $this->purge([$post->id, ...$ids], keep: $post->id);

        return count($ids);
    }

    /**
     * Everything a deleted thread held: its posts and their reactions.
     */
    public function deleteThreadPosts(int $discussionId): void
    {
        /* A draft article's posts too: the article scope must not keep them alive. */
        $this->purge(SocialGroupPost::query()->withoutGlobalScope(HidesUnpublishedArticles::class)->where('discussion_id', $discussionId)->pluck('id')->all());
    }

    /**
     * Everything a deleted group held, drafts included, children first, and
     * its members and requests. The
     * foreign keys do this on MySQL and PostgreSQL; SQLite does not enforce
     * them, so it is done here for all three.
     *
     * @return list<string> the article covers to remove from storage
     */
    public function deleteGroupContent(int $groupId): array
    {
        $threads = fn () => SocialGroupDiscussion::query()->withoutGlobalScope(HidesUnpublishedArticles::class)->where('group_id', $groupId)->select('id');
        $polls = fn () => SgPoll::query()->whereIn('discussion_id', $threads())->select('id');

        $covers = SocialGroupArticle::query()->where('group_id', $groupId)->whereNotNull('cover_path')->pluck('cover_path')->all();

        SgPollVote::query()->whereIn('poll_id', $polls())->delete();
        SgPollOption::query()->whereIn('poll_id', $polls())->delete();
        SgPoll::query()->whereIn('discussion_id', $threads())->delete();
        SocialGroupPostReaction::query()->whereIn('post_id', SocialGroupPost::query()->withoutGlobalScope(HidesUnpublishedArticles::class)->where('group_id', $groupId)->select('id'))->delete();
        SocialGroupArticle::query()->where('group_id', $groupId)->delete();
        SocialGroupPost::query()->withoutGlobalScope(HidesUnpublishedArticles::class)->where('group_id', $groupId)->update(['parent_post_id' => null]);
        SocialGroupPost::query()->withoutGlobalScope(HidesUnpublishedArticles::class)->where('group_id', $groupId)->delete();
        $threads()->delete();
        SocialGroupJoinRequest::query()->where('group_id', $groupId)->delete();
        SocialGroupMember::query()->where('group_id', $groupId)->delete();
        SocialGroupUserPrimary::query()->where('group_id', $groupId)->update(['group_id' => null]);

        return array_values(array_map('strval', $covers));
    }

    /**
     * @param list<int|string> $postIds
     */
    private function purge(array $postIds, int|string|null $keep = null): void
    {
        if ($postIds === []) {
            return;
        }

        SocialGroupPostReaction::query()->whereIn('post_id', $postIds)->delete();
        SocialGroupPost::query()->withoutGlobalScope(HidesUnpublishedArticles::class)->whereIn('id', array_values(array_diff($postIds, [$keep])))->delete();
    }

    public function deleted(int $discussionId, int $count): void
    {
        /* An unpublished article's thread still keeps its count right. */
        SocialGroupDiscussion::query()
            ->withoutGlobalScope(HidesUnpublishedArticles::class)
            ->whereKey($discussionId)
            ->update(['comment_count' => SocialGroupDiscussion::query()->getQuery()->raw('CASE WHEN comment_count > '.$count.' THEN comment_count - '.$count.' ELSE 0 END')]);
    }

    private function content(mixed $raw, string $emptyError): string
    {
        $content = trim((string) $raw);

        if ($content === '') {
            throw new BadRequestException($this->trans($emptyError));
        }
        if (mb_strlen($content) > DiscussionCreator::MAX_CONTENT) {
            throw new BadRequestException($this->trans('post_content_too_long'));
        }

        return $content;
    }

    private function trans(string $error): string
    {
        return $this->translator->trans('ernestdefoe-social-groups.lib.errors.'.$error);
    }
}
