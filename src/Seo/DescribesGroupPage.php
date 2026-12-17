<?php

namespace ErnestDefoe\SocialGroups\Seo;

/**
 * What both SEO extensions' drivers write for a group page. fof/seo and
 * ernestdefoe/seo share one API (setTitle, setMetaTag, …) under different
 * namespaces, and both write `robots: index, follow` on every page after the
 * route content has run, so a hidden page's noindex is set again here.
 */
trait DescribesGroupPage
{
    /**
     * @param \FoF\Seo\SeoProperties|\Ernestdefoe\Seo\SeoProperties $properties
     * @return bool whether the page is public (indexable)
     */
    private function describe(PageMeta $meta, object $properties): bool
    {
        $properties->setTitle($meta->title);

        if (! $meta->indexable) {
            $properties->setMetaTag('robots', 'noindex, nofollow');

            return false;
        }

        $properties
            ->setUrl($meta->path)
            ->setCanonicalUrl($meta->path)
            ->setSchemaJson('@type', $meta->schema ?? ($meta->type === 'article' ? 'DiscussionForumPosting' : 'CollectionPage'))
            ->setSchemaJson('name', $meta->title);

        if ($meta->description !== null) {
            $properties->setDescription($meta->description);
        }
        if ($meta->image !== null) {
            $properties->setImage($meta->image);
        }
        if ($meta->type === 'article') {
            $properties->setMetaPropertyTag('og:type', 'article');
            if ($meta->heading !== null) {
                $properties->setSchemaJson('headline', $meta->heading);
            }
            if ($meta->publishedAt !== null) {
                $properties->setPublishedOn($meta->publishedAt);
            }
            if ($meta->updatedAt !== null) {
                $properties->setUpdatedOn($meta->updatedAt);
            }
        }

        return true;
    }
}
