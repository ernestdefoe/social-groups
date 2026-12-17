<?php

namespace ErnestDefoe\SocialGroups\Model\Scope;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * 🚨 The privacy gate for blog articles, as an allow-list: every query for
 * group threads, and for the posts in them, leaves out articles that are not
 * live (drafts, pending, scheduled but not due, unpublished). Feeds, search,
 * the Home feed, RSS, meta, notifications and every other extension that
 * reads through these models get that for free. Only the article endpoints,
 * which decide per viewer, lift it.
 *
 * Applied to SocialGroupDiscussion (on its own id) and SocialGroupPost (on
 * its discussion_id).
 *
 * @implements Scope<Model>
 */
class HidesUnpublishedArticles implements Scope
{
    public function __construct(private string $threadColumn)
    {
    }

    /**
     * @param Builder<covariant Model> $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $column = $model->qualifyColumn($this->threadColumn);

        $builder->whereNotExists(function (QueryBuilder $articles) use ($column) {
            $articles->selectRaw('1')
                ->from('social_group_articles')
                ->whereColumn('social_group_articles.discussion_id', $column)
                ->where('social_group_articles.status', '!=', SocialGroupArticle::PUBLISHED)
                ->where(fn (QueryBuilder $due) => $due->where('social_group_articles.status', '!=', SocialGroupArticle::SCHEDULED)
                    ->orWhereNull('social_group_articles.publish_at')
                    ->orWhere('social_group_articles.publish_at', '>', Carbon::now()));
        });
    }
}
