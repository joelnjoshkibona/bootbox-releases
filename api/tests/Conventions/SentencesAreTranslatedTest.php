<?php

namespace Tests\Conventions;

use App\Platform\Support\LangPaths;
use App\Platform\Support\Languages;
use Tests\Support\SaidSentences;
use Tests\TestCase;

/**
 * Every sentence the platform's code answers a user with has its words in every language Bootbox itself speaks, so a user who
 * chose Swahili is never refused in English. The sentence is its own key: one put together in the code ("…{$name}…")
 * cannot be looked up, so it takes its names and numbers as placeholders (docs/guide/4-translations.md).
 */
class SentencesAreTranslatedTest extends TestCase
{
    /** Read by a developer, not a user: background jobs' logs, a gateway's setup, a request put together wrongly. */
    private const FOR_DEVELOPERS = '#^(Modules/(Kernel/System/Queue/Queue|Core/Messages/Announcements/Jobs|Kernel/System/Logs/(Jobs|Services/LogArchiveService))|Platform/(Http/(SelectController|ListCountsController)|Support/(Sms|Notify|RequestContext|Helpers|Export)|Services/(BaseActivityListService|ListServiceTrait)|Reports/(Report|LiteralRows)\.))'
        .'|/(NotificationDispatchService|TrackScheduledEventService|WorkflowRegistry|UsersLocationAssignmentService|SettingsCreateService|QueueJobDispatchService|QueueStatusService|SendNotificationJob|\w+Mail|\w+Factory)\.php$#';

    /** Bootbox's own besides English. One a product adds shows English for a sentence it has not translated yet. */
    private const LANGUAGES = ['sw'];

    /** Kept with the data, not said: a new workflow's first step, the log's name for the phone app. */
    private const KEPT = ['The owner', 'Phone app'];

    public function test_every_sentence_a_user_reads_has_its_words_in_every_language(): void
    {
        $problems = [];
        foreach (['Http', 'Platform', 'Modules/Kernel', 'Modules/Core'] as $folder) { // a product's own modules are its developer's
            foreach (SaidSentences::in(app_path($folder)) as $said) {
                $at = "{$folder}/{$said['file']}";
                if (preg_match(self::FOR_DEVELOPERS, $at) || in_array($said['text'], self::KEPT, true) || preg_match('/^(\w+\.\w+|Y-m-d.*|monday .*)$/', $said['text'])) {
                    continue;
                }
                if ($said['built']) {
                    $problems[] = "{$at}:{$said['line']}: put together in the code, use a placeholder: {$said['text']}";

                    continue;
                }
                foreach (self::LANGUAGES as $language) {
                    if (! trans()->hasForLocale($said['text'], $language)) {
                        $problems[] = "{$at}:{$said['line']}: no words in {$language}: {$said['text']}";
                    }
                }
            }
        }

        $this->assertSame([], $problems, 'Give each its words in Lang/<language>.json of its module (lang/<language>.json outside one):'.PHP_EOL.implode(PHP_EOL, $problems));
    }

    public function test_a_translated_sentence_keeps_its_placeholders_and_names_the_terms(): void
    {
        $holes = fn (string $text) => collect(preg_match_all('/:[a-z]+\b/', (string) preg_replace('/@[.\w]*:\{[^}]+\}/', '', $text), $m) ? $m[0] : [])->unique()->sort()->values()->all();
        $problems = [];
        foreach (array_keys(Languages::known()) as $language) {
            foreach (LangPaths::sentences($language) as $file) {
                foreach (json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) as $sentence => $words) {
                    if ($holes($sentence) !== $holes($words)) {
                        $problems[] = "{$language}: other placeholders: {$sentence}";
                    }
                    if ($language === 'en' && preg_match('/(?<![:.])\b(locations?|organizations?)\b(?!\'\})/i', $words)) {
                        $problems[] = "en: link the term: {$words}";
                    }
                }
            }
        }
        foreach (LangPaths::sentences('sw') as $file) { // a sentence that names a term is linked in English too, so a product's name reaches it
            foreach (array_keys(json_decode((string) file_get_contents($file), true)) as $sentence) {
                if (preg_match('/(?<!:)\b(locations?|organizations?)\b/i', $sentence) && ! trans()->hasForLocale($sentence, 'en')) {
                    $problems[] = "en: names a term, so it needs its line in en.json: {$sentence}";
                }
            }
        }

        $this->assertSame([], $problems, implode(PHP_EOL, $problems));
    }
}
