<?php

namespace ErnestDefoe\SocialGroups\Support;

/**
 * A thread without a written heading is named after its first words. Before
 * 2.17 those were taken from the raw source, so some names carry markup:
 * Markdown ("**short steps**"), BBCode ("[b]…[/b]") or Scribe's HTML
 * ("<p>…</p>"). Shown, they read as the words alone.
 *
 * 🚨 Known tags and markers only: a plain title like "x <y" stays as it is,
 * which strip_tags() would cut short.
 */
final class PlainTitle
{
    private const HTML = '#</?(?:p|br|strong|b|em|i|u|s|del|ins|mark|span|div|a|code|pre|blockquote|h[1-6]|ul|ol|li|img|figure|hr)(?:\s[^<>]*)?/?>#i';
    private const BBCODE = '#\[/?(?:b|i|u|s|url|img|code|quote|list|\*|color|size|center|spoiler|upl-[a-z-]+)(?:[= ][^\]]*)?\]#i';
    private const MARKDOWN = '#\*\*|__|~~|`#';

    public static function of(string $title): string
    {
        $text = preg_replace([self::HTML, self::BBCODE, self::MARKDOWN], ' ', $title) ?? $title;
        if ($text !== $title) {
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
