<?php

namespace App\Platform\Support\Tests;

use App\Platform\Support\Helpers;
use App\Platform\Support\JsonTranslationLoader;
use App\Platform\Support\Words;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Translation\Translator;
use Tests\TestCase;

/**
 * A product's words in the API: its names for the platform's terms reach every message that links them, a message it
 * replaces wins, and its Swahili is optional (left out, Swahili stays the platform's). Its own words files name only
 * messages the platform has and give each term all three forms.
 */
class ProductWordsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/product-words-'.uniqid();
        $this->write('en/terms.json', ['location' => 'Location', 'locations' => 'Locations', 'aLocation' => 'a location']);
        $this->write('sw/terms.json', ['location' => 'Eneo', 'locations' => 'Maeneo', 'aLocation' => 'eneo']);
        $this->write('en/messages.json', ['here' => "Not at your @.lower:{'terms.location'}.", 'many' => ':count @.lower:{\'terms.locations\'}', 'saved' => "@:{'terms.location'} saved."]);
        $this->write('sw/messages.json', ['here' => "Haipo kwenye @.lower:{'terms.location'} lako.", 'many' => "@:{'terms.locations'} :count", 'saved' => 'Eneo limehifadhiwa.']);
        $this->write('en/mail.php', null, "<?php return ['subject' => 'Welcome to @.lower:{\\'terms.aLocation\\'}'];");
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function write(string $file, ?array $data, ?string $raw = null): void
    {
        @mkdir(dirname($this->dir.'/'.$file), 0777, true);
        file_put_contents($this->dir.'/'.$file, $raw ?? json_encode($data));
    }

    private function translator(string $locale): Translator
    {
        $t = new Translator(new JsonTranslationLoader(new Filesystem, $this->dir, new Words($this->dir)), $locale);
        $t->setFallback('en');

        return $t;
    }

    public function test_the_platform_spells_its_own_terms(): void
    {
        $this->assertSame('Not at your location.', $this->translator('en')->get('messages.here'));
        $this->assertSame('3 locations', $this->translator('en')->get('messages.many', ['count' => 3]));
        $this->assertSame('Welcome to a location', $this->translator('en')->get('mail.subject'));
    }

    public function test_a_products_terms_and_messages_win_and_its_swahili_is_optional(): void
    {
        $this->write('product/en.json', [
            'terms' => ['location' => 'Depot', 'locations' => 'Depots', 'aLocation' => 'a depot'],
            'messages' => ['messages.saved' => 'Depot saved, with its buses.'],
        ]);

        $en = $this->translator('en');
        $this->assertSame('Not at your depot.', $en->get('messages.here'));
        $this->assertSame('Welcome to a depot', $en->get('mail.subject'));
        $this->assertSame('Depot saved, with its buses.', $en->get('messages.saved'));

        $sw = $this->translator('sw');
        $this->assertSame('Haipo kwenye eneo lako.', $sw->get('messages.here'), 'no Swahili from the product: the platform\'s, never English');
        $this->assertSame('Eneo limehifadhiwa.', $sw->get('messages.saved'));

        $this->write('product/sw.json', ['terms' => ['location' => 'Depo', 'locations' => 'Depo', 'aLocation' => 'depo']]);
        $this->assertSame('Depo 2', $this->translator('sw')->get('messages.many', ['count' => 2]));
    }

    public function test_a_message_written_out_in_english_is_replaced_by_its_own_words(): void
    {
        $this->write('product/en.json', ['messages' => ['Record created successfully' => 'Saved, with its @.lower:{\'terms.location\'}.']]);
        $this->write('product/sw.json', ['messages' => ['Record created successfully' => 'Imehifadhiwa.']]);

        $this->assertSame('Saved, with its location.', $this->translator('en')->get('Record created successfully'));
        $this->assertSame('Imehifadhiwa.', $this->translator('sw')->get('Record created successfully'));
        $this->assertSame('OTP sent successfully', $this->translator('en')->get('OTP sent successfully'), 'a message no product replaces stays');
    }

    public function test_a_response_says_its_message_in_the_products_words(): void
    {
        $this->app->setLocale('en');
        $this->app['translator']->addLines(['*.Record created successfully' => 'Saved.'], 'en');

        $this->assertSame('Saved.', Helpers::success(null, 'Record created successfully')['message']);
        $this->assertSame('Something else', Helpers::error('Something else')['message']);
        $this->assertSame('', Helpers::success(null, '')['message']);
    }

    public function test_this_products_own_words_name_real_messages_and_whole_terms(): void
    {
        $forms = [['location', 'locations', 'aLocation'], ['organization', 'organizations', 'anOrganization']];
        $problems = [];
        foreach (glob(lang_path('product/*.json')) ?: [] as $file) {
            $locale = basename($file, '.json');
            $words = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            foreach ($forms as $termForms) {
                $given = array_intersect($termForms, array_keys($words['terms'] ?? []));
                if ($given !== [] && count($given) < 3) {
                    $problems[] = "{$locale}: the {$termForms[0]} term needs all of ".implode(', ', $termForms);
                }
            }
            foreach (array_keys($words['messages'] ?? []) as $key) {
                // a message the code writes out in English is its own key, so it is not looked up here
                // its own key (its module's menu title, menus.Clients) is in English first, the fallback of every language
                if (! Words::isSentence($key) && ! trans()->hasForLocale($key, 'en')) {
                    $problems[] = "{$locale}: messages.{$key} is not a platform message. A word of the product's own (its module's menu title) "
                        .'needs its English too: add it to lang/product/en.json';
                }
            }
        }

        $this->assertSame([], $problems);
    }
}
