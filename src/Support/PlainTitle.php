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
    // What separates lines: a space keeps the words on either side apart.
    private const BLOCK = [
        '#</?(?:p|br|div|blockquote|pre|h[1-6]|ul|ol|li|figure|hr|img)(?:\s[^<>]*)?/?>#i',
        '#\[/?(?:quote|list|\*|center|code|upl-[a-z-]+)(?:[= ][^\]]*)?\]#i',
    ];
    // What sits inside a line: nothing, or "**good**?" would read "good ?".
    private const INLINE = [
        '#</?(?:strong|b|em|i|u|s|del|ins|mark|span|a|code)(?:\s[^<>]*)?>#i',
        '#\[/?(?:b|i|u|s|url|img|color|size|spoiler)(?:[= ][^\]]*)?\]#i',
        '#\*\*|__|~~|`#',
    ];

    public static function of(string $title): string
    {
        $text = preg_replace(self::BLOCK, ' ', $title) ?? $title;
        $text = preg_replace(self::INLINE, '', $text) ?? $text;
        if ($text !== $title) {
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
