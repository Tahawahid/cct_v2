<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlSanitizer
{
    /**
     * Strict allowlist of safe formatting tags for rich-text notes.
     *
     * @var list<string>
     */
    private const ALLOWED_TAGS = [
        'p', 'br', 'div', 'span',
        'b', 'strong', 'i', 'em', 'u', 's', 'strike',
        'ul', 'ol', 'li', 'blockquote',
    ];

    /**
     * Sanitize rich-text note HTML, stripping all scripts, event handlers, and unsafe tags.
     * Returns null if the resulting visible text is empty.
     */
    public static function sanitizeNote(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        $doc->loadHTML(
            '<?xml encoding="UTF-8"><div id="cct-note-root">'.$trimmed.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('cct-note-root');
        if (! $root) {
            return null;
        }

        self::cleanNode($root);

        $visibleText = trim(preg_replace('/\x{00A0}|\s+/u', ' ', $root->textContent) ?? '');
        if ($visibleText === '') {
            return null;
        }

        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= $doc->saveHTML($child);
        }

        return trim($html) !== '' ? trim($html) : null;
    }

    /**
     * Render stored note body safely (handles both plain text and sanitized HTML).
     */
    public static function renderSafe(?string $body): string
    {
        if ($body === null || trim($body) === '') {
            return '';
        }

        // Plain-text note (no HTML tags): escape and preserve line breaks
        if ($body === strip_tags($body)) {
            return nl2br(e($body));
        }

        return self::sanitizeNote($body) ?? '';
    }

    private static function cleanNode(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);

                // Drop dangerous containers and their entire subtree
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'form', 'input', 'textarea', 'button'], true)) {
                    $parent->removeChild($child);
                    continue;
                }

                // Recurse first
                self::cleanNode($child);

                if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                    // Unwrap disallowed tags while keeping their text/safe children
                    while ($child->firstChild) {
                        $parent->insertBefore($child->firstChild, $child);
                    }
                    $parent->removeChild($child);
                    continue;
                }

                // Strip ALL attributes (onclick, style, href, etc.) for zero XSS surface
                while ($child->attributes->length > 0) {
                    $attr = $child->attributes->item(0);
                    if ($attr) {
                        $child->removeAttributeNode($attr);
                    }
                }
            }
        }
    }
}
