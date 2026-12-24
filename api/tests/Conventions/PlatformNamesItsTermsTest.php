<?php

namespace Tests\Conventions;

use App\Platform\Support\LangPaths;
use Illuminate\Support\Arr;
use Tests\TestCase;

/**
 * A platform message that means an organization or a location links the term ("@.lower:{'terms.location'}"), so a
 * product's name for it reaches the API's emails and errors too. One that means something else is listed here.
 */
class PlatformNamesItsTermsTest extends TestCase
{
    /** Messages where the word means something else, by "group.key". */
    private const MEANS_SOMETHING_ELSE = [];

    public function test_no_english_message_says_location_or_organization_as_a_plain_word(): void
    {
        $plain = [];
        foreach (LangPaths::files('en') as $file) {
            $group = pathinfo($file, PATHINFO_FILENAME);
            if (in_array($group, ['terms', 'exports'], true)) {
                continue; // the terms themselves; exports.json is the web's words, checked in the web app
            }
            $lines = str_ends_with($file, '.json') ? json_decode((string) file_get_contents($file), true) : require $file;
            foreach (Arr::dot((array) $lines) as $key => $text) {
                if (! is_string($text)) {
                    continue; // an empty group, such as validation's attributes
                }
                $unlinked = preg_replace('/@(?:\.\w+)?:(?:\{\'terms\.\w+\'\}|terms\.\w+)/', '', (string) $text);
                $unlinked = (string) preg_replace('/:\w+/', '', $unlinked); // a placeholder (:location) is not the word
                if (! in_array("{$group}.{$key}", self::MEANS_SOMETHING_ELSE, true) && preg_match('/\b(locations?|organi[sz]ations?)\b/i', $unlinked)) {
                    $plain[] = "{$group}.{$key}: {$text}";
                }
            }
        }

        $this->assertSame([], $plain, 'Link the term, e.g. "@.lower:{\'terms.location\'}", or list the key as meaning something else:'.PHP_EOL.implode(PHP_EOL, $plain));
    }
}
