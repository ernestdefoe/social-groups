<?php

namespace ErnestDefoe\SocialGroups\Seo;

use Ernestdefoe\Seo\Page\PageDriverInterface;
use Ernestdefoe\Seo\SeoProperties;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The group pages as ernestdefoe/seo describes them. Registered only while
 * ernestdefoe/seo is enabled.
 */
class ErnestdefoeSeoGroupPage implements PageDriverInterface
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

    /** @return void */
    public function handle(ServerRequestInterface $request, SeoProperties $seo)
    {
        $meta = $this->meta->for($request);
        if ($meta !== null) {
            $this->describe($meta, $seo);
        }
    }
}
