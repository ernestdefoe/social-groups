<?php

namespace ErnestDefoe\SocialGroups\Search;

use ErnestDefoe\SocialGroups\Access\GroupAccess;
use ErnestDefoe\SocialGroups\Model\SocialGroup;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The "Groups" tab of the forum's search: group names and descriptions, and
 * the titles and posts of threads, each only from groups the actor can see.
 * Off until an admin turns it on.
 */
class GlobalSearch
{
    public const SETTING = 'ernestdefoe-social-groups.global_search';

    /** The query parameter both listings read. */
    public const PARAM = 'sgSearch';

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected GroupAccess $access,
        protected GroupFulltext $fulltext,
    ) {
    }

    public function enabled(): bool
    {
        return (bool) $this->settings->get(self::SETTING);
    }

    /**
     * Narrows a listing of `social_groups` that is already scoped to what the
     * actor can see.
     *
     * @param Builder<SocialGroup> $groups
     */
    public function groups(Builder $groups, string $term): void
    {
        $words = $this->enabled() ? $this->fulltext->words($term) : [];
        if ($words === []) {
            $groups->whereRaw('1 = 0');

            return;
        }

        $this->fulltext->match($groups->getQuery(), ['social_groups.name', 'social_groups.description'], $words);
    }

    /**
     * Threads across every group the actor can see, matched on their title or
     * on any of their posts. The gallery's hidden thread never shows.
     *
     * @param Builder<\ErnestDefoe\SocialGroups\Model\SocialGroupDiscussion> $threads
     */
    public function threads(Builder $threads, User $actor, string $term): void
    {
        $words = $this->enabled() ? $this->fulltext->words($term) : [];
        if ($words === []) {
            $threads->whereRaw('1 = 0');

            return;
        }

        $visible = $this->access->scopeVisible(SocialGroup::query()->select('social_groups.id'), $actor);

        $threads
            ->whereIn('social_group_discussions.group_id', $visible->toBase())
            ->where(fn (Builder $q) => $q->whereNull('social_group_discussions.is_gallery')
                ->orWhere('social_group_discussions.is_gallery', false))
            ->where(function (Builder $q) use ($words) {
                $this->fulltext->match($q->getQuery(), ['social_group_discussions.title'], $words);
                $q->orWhereExists(function (QueryBuilder $posts) use ($words) {
                    $posts->selectRaw('1')
                        ->from('social_group_posts')
                        ->whereColumn('social_group_posts.discussion_id', 'social_group_discussions.id');
                    $this->fulltext->match($posts, ['social_group_posts.content'], $words);
                });
            })
            ->orderByDesc('social_group_discussions.last_posted_at');
    }
}
