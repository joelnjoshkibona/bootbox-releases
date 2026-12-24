<?php

namespace App\Platform\Support\Tests;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\Export\ExportText;
use App\Platform\Support\Languages;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A language is its folder of words: Bootbox has English and Swahili, and a product adds a third by adding its folder
 * with a language.json naming it. Everything that took two languages takes the product's.
 */
class LanguagesTest extends TestCase
{
    private ?string $dir = null;

    protected function tearDown(): void
    {
        if ($this->dir) {
            File::deleteDirectory($this->dir);
        }
        Languages::flush();
        parent::tearDown();
    }

    public function test_bootbox_speaks_english_then_swahili_each_named_in_its_own_words(): void
    {
        $this->assertSame(['en', 'sw'], Languages::codes());
        $this->assertSame('Kiswahili', Languages::name('sw'));
        $this->assertSame('sw-TZ', Languages::intl('sw'));
        $this->assertSame('Mei', Languages::months('sw')[4]);
        $this->assertSame('sw', Languages::pick('sw'));
        $this->assertSame('en', Languages::pick('xx'));
        $this->assertSame('en', Languages::pick(null));
    }

    public function test_a_third_language_is_a_folder_and_is_then_accepted_everywhere(): void
    {
        $this->dir = storage_path('framework/testing/lang-'.uniqid());
        File::copyDirectory(lang_path('en'), $this->dir.'/en');
        File::copyDirectory(lang_path('sw'), $this->dir.'/sw');
        File::ensureDirectoryExists($this->dir.'/fr');
        File::put($this->dir.'/fr/language.json', json_encode(['name' => 'Français', 'intl' => 'fr-FR']));
        app()->useLangPath($this->dir);
        Languages::flush();

        $this->assertSame(['en', 'fr', 'sw'], Languages::codes());
        $this->assertSame('Français', Languages::name('fr'));
        $this->assertSame('Sept', Languages::months('fr')[8], 'a language that names no months writes English ones');

        // the request's language: French when asked for it
        Route::middleware('api')->get('/api/test-language', fn () => ['locale' => app()->getLocale()]);
        $this->getJson('/api/test-language', ['Accept-Language' => 'fr-FR,fr;q=0.9'])->assertJsonPath('locale', 'fr');
        $this->getJson('/api/test-language', ['Accept-Language' => 'de'])->assertJsonPath('locale', 'en');

        // the organization's language setting offers it and takes it
        $setting = new SettingsModel(['key' => 'language', 'validation_rules' => 'nullable|string|max:10']);
        $this->assertSame([['label' => 'English', 'value' => 'en'], ['label' => 'Français', 'value' => 'fr'], ['label' => 'Kiswahili', 'value' => 'sw']], $setting->choices());
        $this->assertStringEndsWith('|in:en,fr,sw', (string) $setting->rules());

        // an export in French writes French where it has words, English where it has none
        app()->setLocale('fr');
        $this->assertSame('fr', ExportText::current()->locale);
    }
}
