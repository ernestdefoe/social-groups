<?php

namespace ErnestDefoe\SocialGroups\Integration\Sitemap;

use ErnestDefoe\SocialGroups\Model\SocialGroup;
use FoF\Sitemap\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;

/** Public blogs in fof/sitemap. A private blog is never listed. */
class BlogsSitemap extends Resource
{
    /** @return Builder<SocialGroup> */
    public function query(): Builder
    {
        return SocialGroup::query()->where('kind', 'blog')->where('is_private', false);
    }

    /** @param SocialGroup $model */
    public function url($model): string
    {
        return $this->generateRouteUrl('ernestdefoe-social-groups.blog', ['slug' => $model->slug]);
    }

    public function priority(): float
    {
        return 0.6;
    }

    public function frequency(): string
    {
        return 'daily';
    }
}
