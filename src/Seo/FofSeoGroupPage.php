<?php

namespace ErnestDefoe\SocialGroups\Seo;

use FoF\Seo\Breadcrumb\Crumb;
use FoF\Seo\Page\PageDriverInterface;
use FoF\Seo\SeoProperties;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The group pages as fof/seo describes them. Registered only while fof/seo
 * is enabled.
 */
class FofSeoGroupPage implements PageDriverInterface
{
    use DescribesGroupPage;

    public function __construct(protected GroupPageMeta $meta)
    {
    }

    public function extensionDependencies(): array
    {
        return ['ernestdefoe-social-groups'];
    }

    public function handleRoutes(): array
    {
        return [GroupPageMeta::INDEX, GroupPageMeta::SHOW, GroupPageMeta::DISCUSSION];
    }

    public function handle(ServerRequestInterface $request, SeoProperties $properties): void
    {
        $meta = $this->meta->for($request);
        if ($meta === null || ! $this->describe($meta, $properties)) {
            return;
        }

        /* Breadcrumbs arrived in fof/seo 4.0.0-beta.3. */
        if (! class_exists(Crumb::class)) {
            return;
        }

        foreach ($meta->breadcrumb as [$name, $path]) {
            $properties->breadcrumb()->push(new Crumb($name, $path !== null ? $properties->withApplicationPath($path) : null));
        }
    }
}
