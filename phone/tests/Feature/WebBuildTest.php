<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** every path inside the app returns the web build's index.html; Vue's router takes it from there. */
class WebBuildTest extends TestCase
{
    private string $index;

    private ?string $kept = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->index = public_path('spa/index.html');
        $this->kept = is_file($this->index) ? file_get_contents($this->index) : null;
    }

    protected function tearDown(): void
    {
        $this->kept === null ? File::delete($this->index) : file_put_contents($this->index, $this->kept);
        parent::tearDown();
    }

    public function test_every_path_returns_the_web_build(): void
    {
        File::ensureDirectoryExists(dirname($this->index));
        file_put_contents($this->index, '<!doctype html><div id="app"></div><script src="/assets/app.js?v=1"></script>');

        foreach (['/', '/k/tasks', '/k/tasks/TK-0001?tab=history'] as $path) {
            $this->get($path)->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8')->assertSee('<div id="app">', false);
        }
    }

    public function test_the_app_ships_the_build_and_never_the_interface_source(): void
    {
        $left_out = config('nativephp.cleanup_exclude_files');

        $this->assertDirectoryExists(base_path('ui/src'), 'the interface\'s source is ui/');
        $this->assertContains('ui', $left_out, 'ui/ and its node_modules stay out of the app bundle');
        $this->assertNotContains('public/spa', $left_out, 'the build the app serves goes in');
        $this->assertContains('.env.release*', $left_out, 'the release\'s server settings never ship in the app');
        $this->assertContains('brand', $left_out, 'the brand\'s inputs stay out: the app carries what npm run brand drew');
        $this->assertContains('ci.yml', $left_out, 'the CI\'s jobs stay out of the app');
    }

    public function test_a_missing_build_says_so(): void
    {
        File::delete($this->index);

        $this->get('/k/tasks')->assertStatus(503)->assertSee('run scripts/build-web.sh');
    }
}
