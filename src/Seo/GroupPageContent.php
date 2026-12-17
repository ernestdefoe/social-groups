<?php

namespace ErnestDefoe\SocialGroups\Seo;

use Flarum\Extension\ExtensionManager;
use Flarum\Frontend\Document;
use Flarum\Http\UrlGenerator;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The <head> and crawler content of the group pages. With fof/seo or
 * ernestdefoe/seo enabled, that extension writes the Open Graph, Twitter and
 * robots tags (see DescribesGroupPage), so here only the title, description,
 * canonical link and crawler body are set, and nothing appears twice.
 */
class GroupPageContent
{
    public function __construct(
        protected GroupPageMeta $meta,
        protected ExtensionManager $extensions,
        protected UrlGenerator $url,
    ) {
    }

    public function __invoke(Document $document, ServerRequestInterface $request): void
    {
        $meta = $this->meta->for($request);
        if ($meta === null) {
            return;
        }

        $base = rtrim($this->url->to('forum')->base(), '/');

        $document->title = $meta->title;
        $document->meta['description'] = $meta->description ?? '';
        if ($meta->description === null) {
            unset($document->meta['description']);
        }

        if (! $meta->indexable) {
            $document->meta['robots'] = 'noindex, nofollow';
        } else {
            $document->canonicalUrl = $base.$meta->path;
            $document->content = $this->body($meta, $base);
        }

        if ($this->extensions->isEnabled('fof-seo') || $this->extensions->isEnabled('ernestdefoe-seo')) {
            return;
        }

        $tags = [
            'og:type' => $meta->type,
            'og:title' => $meta->title,
            'og:url' => $meta->indexable ? $base.$meta->path : null,
            'og:description' => $meta->description,
            'og:image' => $meta->image,
        ];
        foreach ($tags as $property => $value) {
            if ($value !== null && $value !== '') {
                $document->head[] = '<meta property="'.e($property).'" content="'.e($value).'">';
            }
        }

        $document->meta['twitter:card'] = $meta->image ? 'summary_large_image' : 'summary';
        $document->meta['twitter:title'] = $meta->title;
        if ($meta->description) {
            $document->meta['twitter:description'] = $meta->description;
        }
    }

    /**
     * What a crawler reads in <noscript>: the heading, the words, and links
     * to a public group's threads. Everything is escaped text.
     */
    private function body(PageMeta $meta, string $base): string
    {
        $html = $meta->heading !== null ? '<h1>'.e($meta->heading).'</h1>' : '';

        if ($meta->body !== null) {
            $html .= '<div>'.nl2br(e($meta->body)).'</div>';
        }

        if ($meta->links !== []) {
            $html .= '<ul>';
            foreach ($meta->links as [$title, $path]) {
                $html .= '<li><a href="'.e($base.$path).'">'.e($title).'</a></li>';
            }
            $html .= '</ul>';
        }

        return '<div class="container">'.$html.'</div>';
    }
}
