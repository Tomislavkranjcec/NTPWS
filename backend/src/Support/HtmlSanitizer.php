<?php
declare(strict_types=1);

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Sanitizacija HTML-a iz uređivača obogaćenog teksta (whitelist pristup).
 * Zadržavaju se samo dopuštene oznake i atributi; script/style/iframe uklanjaju se zajedno sa sadržajem,
 * ostale nedopuštene oznake zamjenjuju se svojim tekstualnim sadržajem.
 */
final class HtmlSanitizer
{
    private const ALLOWED = [
        'p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [],
        'h2' => [], 'h3' => [], 'h4' => [], 'ul' => [], 'ol' => [], 'li' => [],
        'blockquote' => [], 'code' => [], 'pre' => [], 'hr' => [],
        'a' => ['href'],
    ];

    private const DROP_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math', 'form', 'textarea', 'select'];

    public static function clean(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        // LIBXML_NONET: bez dohvaćanja vanjskih resursa
        $doc->loadHTML(
            '<?xml encoding="UTF-8"?><!DOCTYPE html><html><body><div id="__root">' . $html . '</div></body></html>',
            LIBXML_NONET | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('__root');
        if ($root === null) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
        }
        self::cleanChildren($root, $doc);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        return trim($out);
    }

    /** Čisti tekst iz HTML-a (za sažetke, pretraživanje). */
    public static function toText(string $html): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '</p>', '</li>'], ["\n", "\n", "\n"], $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\n{3,}/', "\n\n", $text) ?? '');
    }

    private static function cleanChildren(DOMNode $node, DOMDocument $doc): void
    {
        // kopija liste jer se čvorovi mijenjaju tijekom iteracije
        $children = iterator_to_array($node->childNodes);
        foreach ($children as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                continue;
            }
            if (!$child instanceof DOMElement) {
                $node->removeChild($child); // komentari, CDATA, processing instructions
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $node->removeChild($child);
                continue;
            }
            self::cleanChildren($child, $doc);

            if (!array_key_exists($tag, self::ALLOWED)) {
                // zamijeni element njegovom djecom (zadrži tekst)
                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            $allowedAttrs = self::ALLOWED[$tag];
            foreach (iterator_to_array($child->attributes) as $attr) {
                if (!in_array(strtolower($attr->name), $allowedAttrs, true)) {
                    $child->removeAttribute($attr->name);
                }
            }
            if ($tag === 'a') {
                $href = trim($child->getAttribute('href'));
                if (!preg_match('#^(https?://|mailto:)#i', $href)) {
                    $child->removeAttribute('href');
                } else {
                    $child->setAttribute('rel', 'noopener noreferrer nofollow');
                    $child->setAttribute('target', '_blank');
                }
            }
        }
    }
}
