<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Cleans report text edited in the browser before it is stored or turned into
 * a PDF. Only plain document markup survives (paragraphs, tables, bold, ...)
 * with a known set of report classes; scripts, links, images, styles and every
 * other attribute are removed.
 */
class ReportHtml
{
    /** The editable parts of a report: header subtitle, header document block, footer and body. */
    public const REGIONS = ['sub', 'doc', 'footer', 'body'];

    private const TAGS = ['p', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 'br', 'h1', 'h2', 'h3', 'h4',
        'table', 'thead', 'tbody', 'tr', 'th', 'td', 'ul', 'ol', 'li'];

    /** Removed together with everything inside them. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'img', 'svg', 'math', 'link', 'meta',
        'form', 'input', 'button', 'select', 'textarea', 'template', 'video', 'audio', 'canvas', 'head', 'title', 'noscript'];

    private const CLASS_PATTERN = '/^[a-z][a-z0-9-]{0,40}$/';

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="dae-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('dae-root');
        if (! $root) {
            return '';
        }
        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    /** @param  array<string, mixed>  $regions */
    public static function cleanRegions(array $regions): array
    {
        $clean = [];
        foreach (self::REGIONS as $key) {
            $clean[$key] = self::clean(is_string($regions[$key] ?? null) ? $regions[$key] : '');
        }

        return $clean;
    }

    /** Plain text of the cleaned markup, used to tell whether anything was really written. */
    public static function text(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $node->removeChild($child);

                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);

                continue;
            }
            self::walk($child);
            if (! in_array($tag, self::TAGS, true)) {
                // Unknown element (a, font, section, ...): keep its text, drop the element.
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }
            self::cleanAttributes($child, $tag);
        }
    }

    private static function cleanAttributes(DOMElement $el, string $tag): void
    {
        $keep = [];
        $classes = array_filter(preg_split('/\s+/', (string) $el->getAttribute('class')) ?: [], fn ($c) => preg_match(self::CLASS_PATTERN, $c));
        if ($classes) {
            $keep['class'] = implode(' ', $classes);
        }
        if (in_array($tag, ['td', 'th'], true)) {
            foreach (['colspan', 'rowspan'] as $span) {
                $value = (int) $el->getAttribute($span);
                if ($value > 1 && $value <= 20) {
                    $keep[$span] = (string) $value;
                }
            }
        }
        foreach (iterator_to_array($el->attributes) as $attribute) {
            $el->removeAttribute($attribute->nodeName);
        }
        foreach ($keep as $name => $value) {
            $el->setAttribute($name, $value);
        }
    }
}
