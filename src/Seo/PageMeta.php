<?php

namespace ErnestDefoe\SocialGroups\Seo;

/**
 * What a group page says about itself in <head>. `indexable` false means
 * noindex; a page the visitor may not see carries no group content at all.
 */
final class PageMeta
{
    /**
     * @param list<array{0: string, 1: ?string}> $breadcrumb name and path, the page itself last
     * @param list<array{0: string, 1: string}> $links      a few public links for crawlers: title and path
     * @param string|null $schema the schema.org type, when not the default for $type
     */
    public function __construct(
        public readonly string $title,
        public readonly ?string $description,
        public readonly string $path,
        public readonly bool $indexable,
        public readonly string $type = 'website',
        public readonly ?string $image = null,
        public readonly ?string $heading = null,
        public readonly ?string $body = null,
        public readonly array $breadcrumb = [],
        public readonly array $links = [],
        public readonly ?string $publishedAt = null,
        public readonly ?string $updatedAt = null,
        public readonly ?string $schema = null,
    ) {
    }
}
