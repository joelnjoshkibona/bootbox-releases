<?php

namespace App\Modules\Kernel\Content\Help\Tests;

use App\Modules\Kernel\Content\Help\Services\HelpArticlesService;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HelpArticlesTest extends TestCase
{
    public function test_every_signed_in_user_reads_the_guide_and_a_screens_articles(): void
    {
        $file = storage_path('framework/testing/help.json');
        File::ensureDirectoryExists(dirname($file));
        File::put($file, json_encode([
            ['id' => 'invite-someone', 'lang' => 'en', 'title' => 'Invite someone', 'module' => 'Users', 'who' => 'Users.create', 'screens' => ['users'], 'related' => [], 'summary' => 'Send an invitation.', 'html' => '<p>Open Users.</p>', 'text' => 'Open Users.'],
            ['id' => 'find-a-log', 'lang' => 'en', 'title' => 'Find a log', 'module' => 'System', 'who' => 'Logs.list', 'screens' => ['logs'], 'related' => [], 'summary' => 'Search the logs.', 'html' => '<p>Open Logs.</p>', 'text' => 'Open Logs.'],
        ]));
        config(['help.file' => $file]);

        $this->getJson('/api/help')->assertUnauthorized();
        Sanctum::actingAs(UsersModel::factory()->create());

        $this->getJson('/api/help')->assertOk()->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.html');
        $this->getJson('/api/help?screen=users')->assertOk()->assertJsonPath('data.0.id', 'invite-someone')->assertJsonCount(1, 'data');
        $this->getJson('/api/help/invite-someone')->assertOk()->assertJsonPath('data.html', '<p>Open Users.</p>');
        $this->getJson('/api/help/nothing-here')->assertNotFound();
    }

    public function test_the_guide_searches_falls_back_to_english_and_serves_its_pictures(): void
    {
        $dir = storage_path('framework/testing/help');
        File::ensureDirectoryExists($dir.'/shots');
        File::put($dir.'/help.json', json_encode([
            ['id' => 'export-a-list', 'lang' => 'en', 'title' => 'Export a list', 'module' => 'Exports', 'who' => 'Anyone', 'screens' => ['users'], 'related' => [], 'summary' => 'Runs in the background.', 'html' => '<p>x</p>', 'text' => 'Choose Excel, CSV or PDF.'],
            ['id' => 'restore-from-trash', 'lang' => 'en', 'title' => 'Bring back something you deleted', 'module' => 'Trash', 'who' => 'Anyone', 'screens' => ['trash'], 'related' => [], 'summary' => 'Deleted records wait.', 'html' => '<p>y</p>', 'text' => 'Tap Restore.'],
            ['id' => 'export-a-list', 'lang' => 'sw', 'title' => 'Hamisha orodha', 'module' => 'Exports', 'who' => 'Yeyote', 'screens' => ['users'], 'related' => [], 'summary' => 'Inafanyika nyuma.', 'html' => '<p>z</p>', 'text' => 'Chagua Excel.'],
        ]));
        File::put($dir.'/shots/export-a-list-1__desktop-light.png', 'PNG');
        config(['help.file' => $dir.'/help.json', 'help.shots' => $dir.'/shots']);

        $this->getJson('/api/help/shots/export-a-list-1__desktop-light.png')->assertUnauthorized();
        Sanctum::actingAs(UsersModel::factory()->create());

        // every word must match: title, module, summary or the article's text
        $this->getJson('/api/help?q=excel%20pdf')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 'export-a-list');
        $this->getJson('/api/help?q=restore')->assertOk()->assertJsonPath('data.0.id', 'restore-from-trash');
        $this->getJson('/api/help?q=nothing%20like%20this')->assertOk()->assertJsonCount(0, 'data');

        // another language is another folder; one with no articles reads English
        $this->getJson('/api/help?lang=sw')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Hamisha orodha');
        $this->getJson('/api/help?lang=fr')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/help/restore-from-trash?lang=fr')->assertOk()->assertJsonPath('data.lang', 'en');

        // pictures: only a plain file name in the shots folder
        $this->get('/api/help/shots/export-a-list-1__desktop-light.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/api/help/shots/export-a-list-1__phone-light.png')->assertNotFound();
        $this->get('/api/help/shots/..%2Fhelp.json')->assertNotFound();
        $this->get('/api/help/shots/help.json')->assertNotFound();
    }

    public function test_the_shipped_guide_is_built_and_a_picture_not_taken_yet_says_so(): void
    {
        // pictures are retaken in their own pull request, so an article may name one the server does not have yet: it is
        // not found, and the article carries the words the reader shows in its place
        $file = config('help.file');
        $this->assertFileExists($file, 'run node tools/help/build.js');
        $articles = json_decode((string) file_get_contents($file), true);
        $this->assertNotEmpty($articles);
        foreach ($articles as $a) {
            $this->assertSame(substr_count($a['html'], '<figure class="help-shot"'), substr_count($a['html'], 'data-coming="'), "{$a['id']}: every picture has its words");
        }
        Sanctum::actingAs(UsersModel::factory()->create());
        $this->get('/api/help/shots/not-taken-yet-1__desktop-light.png')->assertNotFound();
        // and every picture that was taken is served, the phone app's too, or the reader would see those words for good
        $served = app(HelpArticlesService::class);
        $refused = array_filter(array_map('basename', glob(config('help.shots').'/*.png')), fn ($shot) => $served->shot($shot) === null);
        $this->assertSame([], array_values($refused));
    }

    public function test_a_switched_off_features_articles_and_the_links_to_them_are_left_out(): void
    {
        $this->needsModule('Reports');
        $file = storage_path('framework/testing/help-switch.json');
        File::ensureDirectoryExists(dirname($file));
        File::put($file, json_encode([
            ['id' => 'build-a-chart', 'lang' => 'en', 'title' => 'Build a chart', 'module' => 'Reports', 'who' => 'Anyone', 'screens' => ['reports'], 'related' => [], 'summary' => 'A chart.', 'html' => '<p>a</p>', 'text' => 'a'],
            ['id' => 'export-a-list', 'lang' => 'en', 'title' => 'Export a list', 'module' => 'Exports', 'who' => 'Anyone', 'screens' => ['users'], 'related' => ['build-a-chart'], 'summary' => 'An export.', 'html' => '<p>b</p>', 'text' => 'b'],
            ['id' => 'everything-you-can-do', 'lang' => 'en', 'title' => 'Everything you can do', 'module' => 'Start here', 'who' => 'Everyone', 'screens' => [], 'related' => [], 'summary' => 'Every guide.', 'text' => 'c',
                'html' => "<p>Every guide.</p>\n<h3>Reports</h3>\n<ul><li data-module=\"Reports\"><a href=\"#/help/build-a-chart\">Build a chart</a>: A chart.</li></ul>\n<h3>Exports</h3>\n<ul><li data-module=\"Exports\"><a href=\"#/help/export-a-list\">Export a list</a>: An export.</li></ul>"],
        ]));
        config(['help.file' => $file]);
        Sanctum::actingAs(UsersModel::factory()->create());

        $this->getJson('/api/help')->assertOk()->assertJsonCount(3, 'data');
        $this->assertStringContainsString('Build a chart', $this->getJson('/api/help/everything-you-can-do')->json('data.html'));
        $this->getJson('/api/help/export-a-list')->assertOk()->assertJsonPath('data.related', ['build-a-chart']);

        config(['modules.switches.reports' => false]);
        ModuleRegistry::flush();
        try {
            $this->getJson('/api/help')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', 'export-a-list');
            // the overview lists only what is there: the line, and its heading left empty, go
            $all = $this->getJson('/api/help/everything-you-can-do')->json('data.html');
            $this->assertStringNotContainsString('Build a chart', $all);
            $this->assertStringNotContainsString('<h3>Reports</h3>', $all);
            $this->assertStringContainsString('Export a list', $all);
            $this->getJson('/api/help/build-a-chart')->assertNotFound();
            $this->getJson('/api/help/export-a-list')->assertOk()->assertJsonPath('data.related', []);
        } finally {
            ModuleRegistry::flush();
        }
    }
}
