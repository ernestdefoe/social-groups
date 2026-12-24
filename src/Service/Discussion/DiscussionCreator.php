<?php

namespace ErnestDefoe\SocialGroups\Service\Discussion;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Access\GroupAccess;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupDiscussion;
use ErnestDefoe\SocialGroups\Model\SocialGroupPost;
use ErnestDefoe\SocialGroups\Service\Poll\Polls;
use ErnestDefoe\SocialGroups\Support\LinkPreviewSanitizer;
use ErnestDefoe\SocialGroups\Support\PendingDiscussionPayload;
use Flarum\Formatter\Formatter;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;
use s9e\TextFormatter\Utils;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tobyz\JsonApiServer\Exception\BadRequestException;

/**
 * Starting a thread: the posting gate, the checks on what was written, and
 * the first post and poll that are created with it.
 */
class DiscussionCreator
{
    public const MAX_CONTENT = 20000;

    public function __construct(
        protected GroupAccess $access,
        protected Polls $polls,
        protected Formatter $formatter,
        protected TranslatorInterface $translator,
    ) {
    }

    /**
     * Fills the new discussion from the request. A thread needs words or a
     * poll; without a title it takes the first 80 characters of either, kept
     * for links and meta but not shown as a heading.
     *
     * @param array<string, mixed> $attributes
     */
    public function prepare(SocialGroupDiscussion $discussion, User $actor, array $attributes): void
    {
        $group = SocialGroup::query()->find((int) $discussion->group_id);
        if ($group === null) {
            throw new BadRequestException($this->trans('group_not_found'));
        }
        if (! $this->access->canPost($actor, $group)) {
            throw new PermissionDeniedException();
        }
        /* A blog takes articles (ArticleWriter); its posts from before it became one stay. */
        if ($group->isBlog()) {
            throw new PermissionDeniedException();
        }

        $content = trim((string) ($attributes['content'] ?? ''));
        $poll = $this->polls->normalise($attributes['poll'] ?? null);

        if ($content === '' && $poll === null) {
            throw new BadRequestException($this->trans('content_or_poll_required'));
        }
        if (mb_strlen($content) > self::MAX_CONTENT) {
            throw new BadRequestException($this->trans('post_content_too_long'));
        }

        $discussion->title = trim((string) preg_replace('/\s+/u', ' ', (string) $discussion->title));
        $discussion->has_heading = $discussion->title !== '';

        if ($discussion->title === '') {
            $source = $content !== '' ? $this->plainText($content) : '';
            $source = $source !== '' ? $source : (string) ($poll['question'] ?? '');
            $discussion->title = mb_strlen($source) > 80 ? mb_substr($source, 0, 80).'…' : $source;
        }
        if (mb_strlen($discussion->title) > 255) {
            throw new BadRequestException($this->trans('title_too_long'));
        }

        $now = Carbon::now();
        $discussion->user_id = $actor->id;
        $discussion->comment_count = 1;
        $discussion->last_posted_at = $now;
        $discussion->last_posted_user_id = $actor->id;
        $discussion->is_locked = false;
        $discussion->_sgPending = new PendingDiscussionPayload(
            $content,
            is_array($attributes['linkPreview'] ?? null) ? LinkPreviewSanitizer::sanitize($attributes['linkPreview']) : null,
            $poll,
        );
    }

    public function complete(SocialGroupDiscussion $discussion): void
    {
        $pending = $discussion->_sgPending;
        $content = $pending->content ?? '';

        SocialGroupPost::query()->create([
            'discussion_id' => $discussion->id,
            'group_id' => $discussion->group_id,
            'user_id' => $discussion->user_id,
            'content' => $content,
            'content_parsed' => $content !== '' ? $this->formatter->parse($content) : null,
            'link_preview' => $pending?->linkPreview,
        ]);

        if ($pending?->poll !== null) {
            $this->polls->create((int) $discussion->id, $pending->poll);
        }
    }

    private function trans(string $error): string
    {
        return $this->translator->trans('ernestdefoe-social-groups.lib.errors.'.$error);
    }

    /**
     * The words of a post, without its markup: a thread without a heading is
     * named after them. The source can be Markdown, BBCode or (with Scribe)
     * HTML, so it goes through the forum's own formatter first.
     */
    private function plainText(string $content): string
    {
        $text = Utils::removeFormatting($this->formatter->parse($content));

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
