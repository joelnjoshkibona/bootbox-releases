<?php

namespace App\Platform\Support;

/**
 * HtmlSanitizerService
 *
 * PHP-native HTML sanitizer using DOMDocument.
 * Strips dangerous elements (script, iframe, etc.) and event-handler attributes
 * while preserving the safe formatting tags produced by the TipTap WYSIWYG editor.
 *
 * Install `mews/purifier` for a more battle-hardened alternative in production.
 */
class HtmlSanitizerService
{
    /**
     * Safe HTML tags allowed in WYSIWYG content.
     */
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'del',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'ul', 'ol', 'li', 'blockquote', 'pre', 'code',
        'a', 'img', 'span', 'div',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
        'hr', 'figure', 'figcaption', 'mark', 'sup', 'sub',
    ];

    /**
     * Tags dropped with everything in them; any other tag that is not allowed leaves its contents.
     */
    private const DROPPED_TAGS = ['script', 'style', 'link', 'meta', 'noscript', 'head', 'iframe', 'object', 'embed', 'template', 'svg', 'math'];

    /**
     * Allowed attributes: global ones plus tag-specific ones.
     */
    private const ALLOWED_ATTRIBUTES = [
        '*' => ['class', 'id', 'style', 'dir', 'lang'],
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height', 'title'],
        'td' => ['colspan', 'rowspan', 'align', 'valign'],
        'th' => ['colspan', 'rowspan', 'scope', 'align', 'valign'],
        'ol' => ['start', 'type'],
        'li' => ['value'],
    ];

    /**
     * URL schemes considered safe for href/src attributes.
     */
    private const SAFE_URL_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * Sanitize an HTML string.
     *
     * @param  string|null  $html  Raw HTML from the WYSIWYG editor
     * @return string Cleaned HTML safe for storage and rendering
     */
    public function sanitize(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');

        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?><html><body><div>'.$html.'</div></body></html>', LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        // the wrapper keeps the parser from putting a <p> around text that has no tag of its own
        $wrapper = $dom->getElementsByTagName('body')->item(0)?->firstChild;

        // Everything the parser read, not only the wrapper: a stray </div> in the text closes it and what follows lands
        // after it, and what follows a stray </html> lands in a second <html>
        $output = '';
        foreach (iterator_to_array($dom->childNodes, false) as $page) {
            if (! $page instanceof \DOMElement) {
                continue;
            }
            $this->processNode($page);
            if ($wrapper && $page->isSameNode($dom->documentElement)) {
                $this->unwrap($wrapper);
            }
            foreach ($page->childNodes as $child) {
                $output .= $dom->saveHTML($child);
            }
        }

        return $output;
    }

    /**
     * Cleans everything under a node. A tag that is not allowed gives way to its contents, cleaned first: once moved up they
     * would never be looked at again.
     */
    private function processNode(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes, false) as $child) {
            if ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_ENTITY_REF_NODE) {
                continue;
            }

            $tag = strtolower($child->nodeName);
            // a comment, server code (a processing instruction), or a tag whose contents are not words
            if (! $child instanceof \DOMElement || in_array($tag, self::DROPPED_TAGS, true)) {
                $node->removeChild($child);

                continue;
            }

            $this->processNode($child);

            if (in_array($tag, self::ALLOWED_TAGS, true)) {
                $this->cleanAttributes($child, $tag);

                continue;
            }

            $this->unwrap($child);
        }
    }

    /** Puts a tag's contents in its place. */
    private function unwrap(\DOMNode $element): void
    {
        while ($element->firstChild) {
            $element->parentNode->insertBefore($element->firstChild, $element);
        }
        $element->parentNode->removeChild($element);
    }

    /**
     * Remove unsafe attributes from an element.
     */
    private function cleanAttributes(\DOMElement $element, string $tag): void
    {
        $allowedGlobal = self::ALLOWED_ATTRIBUTES['*'];
        $allowedForTag = self::ALLOWED_ATTRIBUTES[$tag] ?? [];
        $allowed = array_merge($allowedGlobal, $allowedForTag);

        $toRemove = [];

        foreach ($element->attributes as $attr) {
            $name = strtolower($attr->name);
            $value = $attr->value;

            // Block all event handlers (onclick, onerror, onload, …)
            if (str_starts_with($name, 'on')) {
                $toRemove[] = $attr->name;

                continue;
            }

            // Remove attributes not in the allowlist
            if (! in_array($name, $allowed, true)) {
                $toRemove[] = $attr->name;

                continue;
            }

            // Validate URL attributes
            if (in_array($name, ['href', 'src', 'action', 'formaction', 'data'], true)) {
                if (! $this->isSafeUrl($value)) {
                    $toRemove[] = $attr->name;

                    continue;
                }
            }

            // Block javascript in inline styles (e.g. expression(), url('javascript:...'))
            if ($name === 'style' && $this->styleHasScript($value)) {
                $toRemove[] = $attr->name;
            }
        }

        foreach ($toRemove as $name) {
            $element->removeAttribute($name);
        }
    }

    /**
     * Return true if the URL uses a safe scheme.
     */
    private function isSafeUrl(string $url): bool
    {
        // a browser ignores tabs, line breaks and control characters in an address: "java\tscript:" runs
        $url = preg_replace('/[\x00-\x20\x7F]+/', '', $url);

        // Allow relative URLs (no colon before the first slash)
        if (! preg_match('/^[a-z][a-z0-9+\-.]*:/i', $url)) {
            return true;
        }

        $scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?? '');

        return in_array($scheme, self::SAFE_URL_SCHEMES, true);
    }

    /**
     * Return true if an inline style value contains potentially dangerous code.
     */
    private function styleHasScript(string $style): bool
    {
        $normalized = preg_replace('/\s+/', '', strtolower($style));

        return str_contains($normalized, 'javascript:')
            || str_contains($normalized, 'expression(')
            || str_contains($normalized, 'vbscript:')
            || str_contains($normalized, '-moz-binding');
    }
}
