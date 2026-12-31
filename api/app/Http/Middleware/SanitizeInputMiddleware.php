<?php

namespace App\Http\Middleware;

use App\Platform\Support\HtmlSanitizerService;
use Closure;
use Illuminate\Http\Request;

/**
 * SanitizeInputMiddleware
 *
 * Applied globally to every incoming request. Covers all modules automatically —
 * no per-module sanitization code needed as long as naming conventions are followed.
 *
 * Rules applied per field:
 *
 *  1. SKIP_KEYS (passwords, tokens) — left completely untouched.
 *
 *  2. Fields whose name ends with "_html" (e.g. body_html, content_html)
 *     — run through HtmlSanitizerService: dangerous tags and event handlers stripped,
 *       safe formatting tags preserved. Any new module that names an HTML field
 *       with the _html suffix is automatically protected.
 *
 *  3. All other string fields (plain text)
 *     — HTML tags stripped (prevents stored XSS in name, email, description, etc.)
 *     — null bytes stripped (null-byte injection vector)
 *     — line endings normalized (CRLF → LF)
 *     — trimming is handled by Laravel's built-in TrimStrings middleware.
 */
class SanitizeInputMiddleware
{
    /**
     * Field names (exact, case-insensitive) that must never be mutated.
     */
    private const SKIP_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'token',
    ];

    /**
     * Field name suffixes that indicate the value contains intentional HTML.
     * These are passed through HtmlSanitizerService rather than plain string cleaning.
     */
    private const HTML_SUFFIXES = ['_html'];

    public function handle(Request $request, Closure $next)
    {
        $request->replace($this->clean($request->input())); // never all(): it copies the files among the text

        return $next($request);
    }

    /**
     * Recursively sanitize an array of input values.
     */
    private function clean(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $result[$key] = $this->clean($value);

                continue;
            }

            if (! is_string($value) || $this->shouldSkip($key)) {
                $result[$key] = $value;

                continue;
            }

            if ($this->isHtmlField($key)) {
                $result[$key] = app(HtmlSanitizerService::class)->sanitize($value);
            } else {
                $result[$key] = $this->sanitizeString($value);
            }
        }

        return $result;
    }

    /**
     * Clean a plain-text field value.
     *
     * Strips actual HTML tags (e.g. <script>, <img src=x>, </div>) but leaves
     * harmless angle-bracket usage intact (e.g. "x < 5", "x > y", "C++ << operator").
     * The regex targets sequences that look like real HTML elements:
     *   - opening tags:  <tagName ...>
     *   - closing tags:  </tagName>
     *   - self-closing:  <tagName ... />
     */
    private function sanitizeString(string $value): string
    {
        // Strip null bytes
        $value = str_replace("\0", '', $value);

        // Normalize line endings
        $value = str_replace("\r\n", "\n", $value);
        $value = str_replace("\r", "\n", $value);

        // Strip HTML tags — matches <tag ...>, </tag>, <tag ... />
        // Does NOT match bare angle brackets like "x < 5" or "a > b"
        $value = preg_replace('/<\/?[a-z][a-z0-9]*\b[^>]*\/?>/i', '', $value);

        return $value;
    }

    private function shouldSkip(string $key): bool
    {
        return in_array(strtolower($key), self::SKIP_KEYS, true);
    }

    private function isHtmlField(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::HTML_SUFFIXES as $suffix) {
            if (str_ends_with($lower, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
