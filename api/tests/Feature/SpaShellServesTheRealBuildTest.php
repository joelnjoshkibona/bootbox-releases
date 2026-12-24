<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The catch-all route (routes/web.php) returns public/index.html verbatim: whatever the web build wrote there
 * (deploy.sh copies web/dist into public/), so it can never drift from the real build. Without a build it sends
 * the path to FRONTEND_URL (development) or answers 503 (production), never a blank page.
 *
 * The real public/index.html (a local build, or none) is moved aside for each test and put back afterwards.
 */
class SpaShellServesTheRealBuildTest extends TestCase
{
    private string $index;

    private ?string $original = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.headless' => false]); // a product's headless .env is not what these tests are about
        $this->index = public_path('index.html');
        $this->original = is_file($this->index) ? file_get_contents($this->index) : null;
        @unlink($this->index);
    }

    protected function tearDown(): void
    {
        @unlink($this->index);
        if ($this->original !== null) {
            file_put_contents($this->index, $this->original);
        }
        parent::tearDown();
    }

    public function test_a_non_api_path_serves_the_built_index_html_verbatim(): void
    {
        $build = '<!doctype html><html><head><title>Bootbox</title><script type="module" src="/assets/app.js?v=1792194235897"></script>'
            .'<link rel="stylesheet" href="/assets/app.css?v=1792194235897"></head><body><div id="app"></div></body></html>';
        file_put_contents($this->index, $build);

        $response = $this->get('/office/tasks');

        $response->assertOk();
        $this->assertSame($build, rtrim($response->getContent(), "\n"));
    }

    public function test_a_headless_api_answers_404_outside_api_even_with_a_build(): void
    {
        // a product whose parts have no web app
        file_put_contents($this->index, '<!doctype html><title>stray</title>');
        config(['app.headless' => true, 'app.url' => 'http://localhost:8000', 'app.frontend_url' => 'http://localhost:5173']);

        $this->get('/')->assertNotFound()->assertJson(['status' => false]);
        $this->get('/office/tasks')->assertNotFound();
        $this->getJson('/api/help')->assertUnauthorized();
    }

    public function test_without_a_build_development_goes_to_the_web_app(): void
    {
        config(['app.url' => 'http://localhost:8000', 'app.frontend_url' => 'http://localhost:5173/']);

        $this->get('/')->assertRedirect('http://localhost:5173/');
        $this->get('/office/tasks?tab=open')->assertRedirect('http://localhost:5173/office/tasks?tab=open');
    }

    public function test_without_a_build_production_says_so(): void
    {
        config(['app.url' => 'https://shop.example', 'app.frontend_url' => 'https://shop.example']);

        $this->get('/')->assertStatus(503)->assertSee('the web app is not built on this server');
    }

    public function test_api_paths_are_excluded_from_the_catch_all(): void
    {
        // Any real api/* route answers on its own; the catch-all must not turn a 401/404 JSON answer into an HTML page.
        $this->getJson('/api/does-not-exist')->assertStatus(404);
    }
}
