<?php

namespace ErnestDefoe\SocialGroups\Tests\integration\forum;

/** The group pages under ernestdefoe/seo. */
class GroupSeoWithErnestdefoeSeoTest extends SeoExtensionTestCase
{
    protected function seoExtensions(): array
    {
        return ['ernestdefoe-seo'];
    }
}
