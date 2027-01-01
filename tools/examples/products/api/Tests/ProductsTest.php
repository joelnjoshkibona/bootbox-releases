<?php

namespace App\Modules\Custom\Work\Products\Tests;

use App\Modules\Custom\Work\Products\ProductsModel;
use App\Modules\Kernel\Content\Menus\Seeders\MenusSeeder;
use App\Platform\Modules\ModuleRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Products end to end through the API: registered, guarded by its permissions, scoped to the organization. */
class ProductsTest extends TestCase
{
    use WorksInOrganizations;

    /** Headers for $user in $org; each user signs in afresh (the test client keeps the last one otherwise). */
    private function as($user, $org): array
    {
        $this->app['auth']->forgetGuards();

        return $this->asUserIn($user, $org);
    }

    /** A record's fields beyond its name, in $org: what every create here sends (related records are made there). */
    private function fields($org): array
    {
        return [
            'sku' => 'Example',
            'price' => '10.50',
        ];
    }

    public function test_the_module_registers_itself(): void
    {
        $this->assertTrue(ModuleRegistry::isEnabled('Products'));
        $this->assertDatabaseHas('permissions', ['name' => 'Products.list']);
        // every menu entry its manifest declares is a row (a module that lives only as a tab declares none)
        foreach (MenusSeeder::entries(ModuleRegistry::get('Products')) as $entry) {
            $this->assertDatabaseHas('menus', ['module_route' => "module:Products:{$entry['url']}"]);
        }
    }

    /**
     * The rules of a new Product, one row each: both sides of every condition, and the value on the limit.
     * A row: what the create sends differently, the field it is refused on (null: it is saved), and the name of a
     * Product that is there already. A rule added to the module adds its rows here.
     */
    public static function newRecordCases(): array
    {
        return [
            'no name' => [['name' => ''], 'name'],
            'a name of 160 characters, the limit' => [['name' => str_repeat('a', 160)], null],
            'a name of 161 characters' => [['name' => str_repeat('a', 161)], 'name'],
            'a name another Product has' => [['name' => 'Taken'], 'name', 'Taken'],
            'a sku of 40 characters, the limit' => [['sku' => str_repeat('a', 40)], null],
            'a sku of 41 characters' => [['sku' => str_repeat('a', 41)], 'sku'],
            'no price' => [['price' => null], 'price'],
        ];
    }

    #[DataProvider('newRecordCases')]
    public function test_a_new_record_follows_its_rules(array $sent, ?string $refusedOn, ?string $taken = null): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeUserIn($org, 'owner'), $org);
        if ($taken !== null) {
            $this->postJson('/api/products/create', ['name' => $taken] + $this->fields($org), $as)->assertCreated();
        }
        $fields = $this->fields($org);
        $before = ProductsModel::query()->withoutGlobalScopes()->count();

        $answer = $this->postJson('/api/products/create', $sent + ['name' => 'A Product'] + $fields, $as);

        $refusedOn === null ? $answer->assertCreated() : $answer->assertStatus(422)->assertJsonValidationErrors($refusedOn);
        // the result, not the message: one more record, or none
        $this->assertSame($before + ($refusedOn === null ? 1 : 0), ProductsModel::query()->withoutGlobalScopes()->count());
    }

    public function test_an_owner_creates_lists_views_edits_and_deletes(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeUserIn($org, 'owner'), $org);

        $uuid = $this->postJson('/api/products/create', ['name' => 'First Product', 'is_admin' => true] + $this->fields($org), $as)
            ->assertCreated()->assertJsonPath('data.name', 'First Product')->json('data.uuid');

        $this->getJson('/api/products/list?filters[search][value]=First', $as)->assertOk()->assertJsonPath('data.data.0.uuid', $uuid);
        $csv = $this->get('/api/products/list/export?filters[search][value]=First', $as)->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8')->streamedContent();
        $this->assertStringContainsString('First Product', $csv); // the list's view as a file
        $started = $this->post('/api/products/list/export', ['filters' => ['search' => ['value' => 'First']]], $as);
        if ($started->getStatusCode() === 202) { // POST: a run, made in the background (the queue runs it at once in tests), the same file
            $run = $this->getJson('/api/reports/runs/'.$started->json('data.uuid'), $as)->assertOk()->json('data');
            $this->assertSame('completed', $run['status'], (string) $run['error_message']);
            $this->assertSame($csv, $this->get("/api/reports/runs/{$run['uuid']}/download", $as)->assertOk()->streamedContent());
        } else { // no module keeps runs: the file at once
            $this->assertStringContainsString('First Product', $started->assertOk()->streamedContent());
        }
        $this->getJson("/api/products/{$uuid}/view", $as)->assertOk()->assertJsonPath('data.name', 'First Product');
        $this->putJson("/api/products/{$uuid}/edit", ['name' => 'Renamed'], $as)->assertOk()->assertJsonPath('data.name', 'Renamed');
        $this->getJson("/api/products/{$uuid}/activity", $as)->assertOk();
        $this->postJson('/api/products/bulk-action', ['action' => 'unknown', 'ids' => [$uuid]], $as)->assertStatus(422);
        $this->getJson("/api/products/{$uuid}/delete/check", $as)->assertOk()->assertJsonPath('data.can_delete', true);
        $this->deleteJson("/api/products/{$uuid}/delete", [], $as)->assertOk();
        $this->getJson("/api/products/{$uuid}/view", $as)->assertNotFound();
    }

    public function test_a_viewer_is_refused_and_another_organization_sees_nothing(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $viewer = $this->makeUserIn($org, 'viewer');
        $uuid = $this->postJson('/api/products/create', ['name' => 'Private'] + $this->fields($org), $this->as($this->makeUserIn($org, 'owner'), $org))->assertCreated()->json('data.uuid');

        $this->postJson('/api/products/create', ['name' => 'Nope'], $this->as($viewer, $org))->assertForbidden();

        $other = $this->makeOrganization('Pwani Agro');
        $theirs = $this->as($this->makeUserIn($other, 'owner'), $other);
        $this->getJson('/api/products/list', $theirs)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson("/api/products/{$uuid}/view", $theirs)->assertNotFound();
    }
}
