<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\forum;

/** The group pages under fof/seo. */
class GroupSeoWithFofSeoTest extends SeoExtensionTestCase
{
    protected function seoExtensions(): array
    {
        return ['flarum-tags', 'fof-seo'];
    }
}
