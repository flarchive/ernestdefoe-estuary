<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary;

/** Short plain-text excerpts from Markdown, BBCode or HTML source, or from a post's parsed XML. */
final class Text
{
    public const EXCERPT = 220;

    /**
     * 🔒 Elements of a post's parsed XML whose words may reach an excerpt. Everything else is left
     * out with all it contains: spoilers, quotes of other posts, code, images, and any tag an
     * extension adds (an allow-list, so a new kind of hidden text stays hidden).
     */
    private const POST_TEXT = ['r', 't', 'p', 'br', 'B', 'I', 'U', 'S', 'DEL', 'EM', 'STRONG', 'URL', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'LIST', 'LI', 'USERMENTION', 'POSTMENTION'];

    /** An excerpt of a comment post from its parsed XML (CommentPost::$parsed_content). */
    public static function excerptFromPost(?string $xml, int $length = self::EXCERPT): ?string
    {
        if ($xml === null || $xml === '') {
            return null;
        }

        // Malformed XML gives no excerpt rather than a warning: the entry just shows without one.
        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        $loaded = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded || $doc->documentElement === null) {
            return null;
        }

        return self::excerpt(htmlspecialchars(self::words($doc->documentElement), ENT_QUOTES | ENT_HTML5), $length);
    }

    private static function words(\DOMNode $node): string
    {
        $text = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $text .= $child->data;
            } elseif ($child instanceof \DOMElement && in_array($child->tagName, self::POST_TEXT, true)) {
                $block = in_array($child->tagName, ['p', 'br', 'LI', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6'], true) ? ' ' : '';
                $text .= $block.self::words($child).$block;
            }
        }

        return $text;
    }

    public static function excerpt(?string $source, int $length = self::EXCERPT): ?string
    {
        if ($source === null) {
            return null;
        }

        // Hidden text goes with its markers, before any marker is stripped: spoilers in BBCode,
        // Markdown (>! … !<) and Discord style (|| … ||). A mention keeps just the name.
        $text = (string) preg_replace('/\[(i?spoiler)\b[^\]]*\].*?\[\/\1\]/isu', ' ', $source);
        $text = (string) preg_replace('/(>|&gt;)!.*?!(<|&lt;)/su', ' ', $text);
        $text = (string) preg_replace('/\|\|.*?\|\|/su', ' ', $text);
        $text = (string) preg_replace('/@"([^"]+)"#[pu]?\d+/u', '@$1', $text);
        $text = strip_tags($text);
        // Images and links keep their words, code fences and BBCode tags go, Markdown marks go.
        $text = (string) preg_replace('/!\[[^\]]*\]\([^)]*\)/u', ' ', $text);
        $text = (string) preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $text);
        $text = (string) preg_replace('/```.*?```/su', ' ', $text);
        $text = (string) preg_replace('/\[\/?[a-z*][^\]]*\]/iu', '', $text);
        $text = (string) preg_replace('/^\s{0,3}(#{1,6}|>|[-*+]|\d+\.)\s+/mu', '', $text);
        $text = (string) preg_replace('/(\*\*|__|~~|`)/u', '', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        $cut = mb_substr($text, 0, $length);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $length * 0.6 ? mb_substr($cut, 0, $space) : $cut, ' ,.;:-').'…';
    }
}
