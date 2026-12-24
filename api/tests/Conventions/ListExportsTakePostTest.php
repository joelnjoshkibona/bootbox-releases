<?php

namespace Tests\Conventions;

use App\Platform\Support\Export\ListExportController;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A list's Export POSTs its view (a run made in the background; GET still sends the file at once), so every route a
 * list exports through takes POST. A module made before it, with Route::get('/x/list/export', …), would answer 405 to
 * every Export: this names it, in Bootbox and in a product's own modules alike.
 */
class ListExportsTakePostTest extends TestCase
{
    public function test_every_list_export_takes_post(): void
    {
        $exports = [];
        $refused = [];
        foreach (Route::getRoutes() as $route) {
            $uses = $route->getAction('uses');
            $controller = is_string($uses) ? ltrim(explode('@', $uses)[0], '\\') : null;
            if ($controller !== ListExportController::class) {
                continue;
            }
            $exports[] = $route->uri();
            if (! in_array('POST', $route->methods(), true)) {
                $refused[] = $route->uri();
            }
        }

        $this->assertNotEmpty($exports, 'the platform\'s own lists export through ListExportController');
        $this->assertSame([], $refused, "These exports take GET only, so Export answers 405: make each Route::match(['get', 'post'], …):\n".implode("\n", $refused));
    }
}
