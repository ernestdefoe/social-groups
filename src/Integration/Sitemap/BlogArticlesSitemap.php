<?php

namespace ErnestDefoe\SocialGroups\Integration\Sitemap;

use Carbon\Carbon;
use ErnestDefoe\SocialGroups\Model\SocialGroupArticle;
use FoF\Sitemap\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;

/**
 * Live articles of public blogs in fof/sitemap. Allow-list: published (or
 * scheduled and due) in a blog that is not private; drafts never.
 */
class BlogArticlesSitemap extends Resource
{
    /** @return Builder<SocialGroupArticle> */
    public function query(): Builder
    {
        return SocialGroupArticle::query()
            ->with('group')
            ->whereHas('group', fn (Builder $group) => $group->where('is_private', false))
            ->where(fn (Builder $q) => $q->where('status', SocialGroupArticle::PUBLISHED)
                ->orWhere(fn (Builder $due) => $due->where('status', SocialGroupArticle::SCHEDULED)->where('publish_at', '<=', Carbon::now())));
    }

    /** @param SocialGroupArticle $model */
    public function url($model): string
    {
        return $this->generateRouteUrl('ernestdefoe-social-groups.article', ['slug' => (string) $model->group?->slug, 'article' => $model->slug]);
    }

    /**
     * Carbon, never null: fof/sitemap 3.1 declares this non-nullable (3.2
     * allows null), and a wider return type fatals every request there.
     *
     * @param SocialGroupArticle $model
     */
    public function lastModifiedAt($model): Carbon
    {
        return $model->updated_at ?? $model->published_at ?? Carbon::now();
    }

    public function priority(): float
    {
        return 0.7;
    }

    public function frequency(): string
    {
        return 'weekly';
    }
}
