<?php

namespace ErnestDefoe\SocialGroups\Gdpr;

use ErnestDefoe\SocialGroups\Model\Scope\HidesUnpublishedArticles;
use ErnestDefoe\SocialGroups\Model\SgPollVote;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use ErnestDefoe\SocialGroups\Model\SocialGroupDiscussion;
use ErnestDefoe\SocialGroups\Model\SocialGroupJoinRequest;
use ErnestDefoe\SocialGroups\Model\SocialGroupMember;
use ErnestDefoe\SocialGroups\Model\SocialGroupPost;
use ErnestDefoe\SocialGroups\Model\SocialGroupPostReaction;
use ErnestDefoe\SocialGroups\Model\SocialGroupUserPrimary;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a member's flarum/gdpr export holds from Social Groups: everything
 * they made, nothing of anyone else's, drafts included (they are theirs).
 * Plain queries and no services, because flarum/gdpr builds its data types
 * with `new`.
 */
class GroupContentExport
{
    /**
     * @return array<string, list<array<string, mixed>>|array<string, mixed>|null>
     */
    public function export(User $user): array
    {
        $id = (int) $user->id;
        $groupName = fn (string $table) => fn (Builder $q) => $q->join('social_groups', 'social_groups.id', '=', "$table.group_id");

        return [
            'groups_created' => SocialGroup::query()->where('user_id', $id)->orderBy('id')
                ->get(['name', 'slug', 'kind', 'tagline', 'description', 'is_private', 'membership_type', 'created_at'])->toArray(),
            'memberships' => SocialGroupMember::query()->where('social_group_members.user_id', $id)
                ->tap($groupName('social_group_members'))->orderBy('social_group_members.id')
                ->get(['social_groups.name as group', 'social_group_members.role', 'social_group_members.joined_at', 'social_group_members.muted_at', 'social_group_members.banned_at'])->toArray(),
            'join_requests' => SocialGroupJoinRequest::query()->where('social_group_join_requests.user_id', $id)
                ->tap($groupName('social_group_join_requests'))->orderBy('social_group_join_requests.id')
                ->get(['social_groups.name as group', 'social_group_join_requests.status', 'social_group_join_requests.created_at'])->toArray(),
            'threads' => SocialGroupDiscussion::query()->withoutGlobalScope(HidesUnpublishedArticles::class)->where('social_group_discussions.user_id', $id)
                ->tap($groupName('social_group_discussions'))->orderBy('social_group_discussions.id')
                ->get(['social_group_discussions.id', 'social_groups.name as group', 'social_group_discussions.title', 'social_group_discussions.created_at'])->toArray(),
            'articles' => SocialGroupArticle::query()->where('social_group_articles.user_id', $id)
                ->tap($groupName('social_group_articles'))->orderBy('social_group_articles.id')
                ->get(['social_group_articles.discussion_id as thread_id', 'social_groups.name as blog', 'social_group_articles.slug', 'social_group_articles.summary', 'social_group_articles.status',
                    'social_group_articles.publish_at', 'social_group_articles.published_at', 'social_group_articles.seo_title', 'social_group_articles.seo_description', 'social_group_articles.created_at'])->toArray(),
            'posts' => SocialGroupPost::query()->withoutGlobalScope(HidesUnpublishedArticles::class)->where('social_group_posts.user_id', $id)->orderBy('social_group_posts.id')
                ->get(['id', 'discussion_id as thread_id', 'parent_post_id', 'content', 'created_at', 'updated_at'])->toArray(),
            'reactions' => SocialGroupPostReaction::query()->where('user_id', $id)->orderBy('created_at')
                ->get(['post_id', 'reaction', 'created_at'])->toArray(),
            'poll_votes' => SgPollVote::query()->where('sg_poll_votes.user_id', $id)
                ->join('sg_polls', 'sg_polls.id', '=', 'sg_poll_votes.poll_id')
                ->join('sg_poll_options', 'sg_poll_options.id', '=', 'sg_poll_votes.option_id')
                ->orderBy('sg_poll_votes.id')
                ->get(['sg_polls.question', 'sg_poll_options.text as choice', 'sg_poll_votes.created_at'])->toArray(),
            'primary_group' => SocialGroupUserPrimary::query()->where('social_group_user_primary.user_id', $id)
                ->leftJoin('social_groups', 'social_groups.id', '=', 'social_group_user_primary.group_id')
                ->value('social_groups.name'),
        ];
    }
}
