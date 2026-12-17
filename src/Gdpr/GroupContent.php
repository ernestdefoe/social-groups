<?php

namespace ErnestDefoe\SocialGroups\Gdpr;

use ErnestDefoe\SocialGroups\Blog\ArticleWriter;
use ErnestDefoe\SocialGroups\Model\Scope\HidesUnpublishedArticles;
use ErnestDefoe\SocialGroups\Model\SgPoll;
use ErnestDefoe\SocialGroups\Model\SgPollOption;
use ErnestDefoe\SocialGroups\Model\SgPollVote;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Model\SocialGroupDiscussion;
use ErnestDefoe\SocialGroups\Model\SocialGroupJoinRequest;
use ErnestDefoe\SocialGroups\Model\SocialGroupMember;
use ErnestDefoe\SocialGroups\Model\SocialGroupPost;
use ErnestDefoe\SocialGroups\Model\SocialGroupPostReaction;
use ErnestDefoe\SocialGroups\Model\SocialGroupUserPrimary;
use ErnestDefoe\SocialGroups\Notification\SocialGroupNewArticleBlueprint;
use ErnestDefoe\SocialGroups\Notification\SocialGroupNewPostBlueprint;
use ErnestDefoe\SocialGroups\Notification\SocialGroupNewReplyBlueprint;
use ErnestDefoe\SocialGroups\Service\Group\GroupImages;
use ErnestDefoe\SocialGroups\Service\Post\PostWriter;
use Flarum\Notification\Notification;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * A member's group content for flarum/gdpr: what an export holds and what
 * an erasure removes. Kept free of flarum/gdpr's classes, so it loads (and
 * is tested) whether or not that extension is installed; GdprData hands it
 * the work.
 *
 * Erasing mirrors core's own posts and discussions: what they wrote goes,
 * threads only go once nothing is left in them, and groups other people
 * are in stay, with a new creator.
 */
class GroupContent
{
    public function __construct(
        protected ConnectionInterface $db,
        protected ArticleWriter $articles,
        protected PostWriter $postWriter,
        protected GroupImages $images,
    ) {
    }

    /**
     * Anonymizing keeps what they wrote under the anonymized name, as core
     * does with posts. Only an open join request goes: it asks managers to
     * decide about a person who is no longer there.
     */
    public function anonymize(User $user): void
    {
        SocialGroupJoinRequest::query()->where('user_id', $user->id)->where('status', 'pending')->delete();
    }

    public function erase(User $user): void
    {
        $id = (int) $user->id;

        /* Their articles, whole: a comment thread without its article means nothing. Covers leave storage. */
        $articleThreads = SocialGroupArticle::query()->where('user_id', $id)->pluck('discussion_id')->all();
        foreach (SocialGroupArticle::query()->where('user_id', $id)->get() as $article) {
            $this->articles->delete($article);
        }

        $this->db->transaction(function () use ($id, $articleThreads) {
            /* Their posts, and the replies under them, as deleting a post does. Ids, not subqueries: MySQL refuses to change a table it reads in the same statement. */
            $mine = fn () => $this->posts()->where('user_id', $id)->select('id');
            $gone = $this->posts()->where(fn (Builder $q) => $q->whereIn('id', $mine())->orWhereIn('parent_post_id', $mine()))->get(['id', 'discussion_id']);

            $postIds = $gone->pluck('id')->all();
            $threadIds = $gone->pluck('discussion_id')->unique()->values()->all();

            foreach (array_chunk($postIds, 500) as $chunk) {
                SocialGroupPostReaction::query()->whereIn('post_id', $chunk)->delete();
                $this->posts()->whereIn('parent_post_id', $chunk)->update(['parent_post_id' => null]);
            }
            foreach (array_chunk($postIds, 500) as $chunk) {
                $this->posts()->whereIn('id', $chunk)->delete();
            }

            $this->tidyThreads($threadIds);
            $this->forgetNotifications($postIds, array_merge($threadIds, $articleThreads));

            SocialGroupPostReaction::query()->where('user_id', $id)->delete();
            SgPollVote::query()->where('user_id', $id)->delete();
            SocialGroupJoinRequest::query()->where('user_id', $id)->delete();
            SocialGroupUserPrimary::query()->where('user_id', $id)->delete();

            $this->leaveGroups($id);
        });
    }

    /**
     * Threads that lost posts: empty ones go (with their polls), the rest
     * count again and show the latest post that is left.
     *
     * @param list<int|string> $threadIds
     */
    private function tidyThreads(array $threadIds): void
    {
        foreach (array_chunk($threadIds, 200) as $chunk) {
            $threads = $this->threads()->whereIn('id', $chunk)->get(['id']);
            foreach ($threads as $thread) {
                $last = $this->posts()->where('discussion_id', $thread->id)->latest('created_at')->latest('id')->first(['user_id', 'created_at']);
                if ($last === null) {
                    $polls = SgPoll::query()->where('discussion_id', $thread->id)->select('id');
                    SgPollVote::query()->whereIn('poll_id', $polls)->delete();
                    SgPollOption::query()->whereIn('poll_id', SgPoll::query()->where('discussion_id', $thread->id)->select('id'))->delete();
                    SgPoll::query()->where('discussion_id', $thread->id)->delete();
                    $this->threads()->whereKey($thread->id)->delete();

                    continue;
                }

                $this->threads()->whereKey($thread->id)->update([
                    'comment_count' => $this->posts()->where('discussion_id', $thread->id)->count(),
                    'last_posted_at' => $last->created_at,
                    'last_posted_user_id' => $last->user_id,
                ]);
            }
        }
    }

    /**
     * @param list<int|string> $postIds
     * @param list<int|string> $threadIds
     */
    private function forgetNotifications(array $postIds, array $threadIds): void
    {
        foreach (array_chunk($postIds, 500) as $chunk) {
            Notification::query()->whereIn('type', [SocialGroupNewPostBlueprint::getType(), SocialGroupNewReplyBlueprint::getType()])->whereIn('subject_id', $chunk)->delete();
        }
        foreach (array_chunk($threadIds, 500) as $chunk) {
            Notification::query()->where('type', SocialGroupNewArticleBlueprint::getType())->whereIn('subject_id', $chunk)->delete();
        }
    }

    /**
     * Out of every group. A group they created passes to its longest-serving
     * moderator, or else its longest-serving member; one nobody else is in
     * goes once nothing is left in it.
     */
    private function leaveGroups(int $id): void
    {
        $groupIds = SocialGroupMember::query()->where('user_id', $id)->pluck('group_id')
            ->merge(SocialGroup::query()->where('user_id', $id)->pluck('id'))
            ->unique()->values()->all();

        SocialGroupMember::query()->where('user_id', $id)->delete();

        foreach (SocialGroup::query()->whereIn('id', $groupIds)->get() as $group) {
            $members = fn () => SocialGroupMember::query()->where('group_id', $group->id)->whereNull('banned_at');

            if ((int) $group->user_id === $id) {
                $heir = $members()->orderByRaw("CASE WHEN role = 'moderator' THEN 0 ELSE 1 END")->orderBy('joined_at')->orderBy('id')->first();
                if ($heir !== null) {
                    $heir->role = 'creator';
                    $heir->save();
                    $group->user_id = $heir->user_id;
                } elseif (! $this->threads()->where('group_id', $group->id)->exists()) {
                    $this->postWriter->deleteGroupContent((int) $group->id);
                    $group->delete();
                    foreach ([$group->image_url, $group->banner_url] as $image) {
                        if ($image) {
                            $this->images->remove($image);
                        }
                    }

                    continue;
                }
            }

            $group->member_count = $members()->count();
            $group->save();
        }
    }

    /** @return Builder<SocialGroupDiscussion> */
    private function threads(): Builder
    {
        return SocialGroupDiscussion::query()->withoutGlobalScope(HidesUnpublishedArticles::class);
    }

    /** @return Builder<SocialGroupPost> */
    private function posts(): Builder
    {
        return SocialGroupPost::query()->withoutGlobalScope(HidesUnpublishedArticles::class);
    }
}
