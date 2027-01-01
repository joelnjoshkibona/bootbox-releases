<?php

namespace App\Modules\Custom\Work\Quotes\Tests;

use App\Modules\Custom\Work\Products\ProductsModel;
use App\Modules\Custom\Work\Quotes\QuotesModel;
use App\Modules\Kernel\Content\Menus\Seeders\MenusSeeder;
use App\Platform\Modules\ModuleRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Quotes end to end through the API: registered, guarded by its permissions, scoped to the organization. */
class QuotesTest extends TestCase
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
            'valid_until' => '2030-01-15',
            'notes' => 'Hello',
            'lines' => [['id' => 'l1', 'item_id' => ProductsModel::factory()->create(['organization_id' => $org->id])->id, 'qty' => 2, 'price' => '10.50']],
        ];
    }

    public function test_the_module_registers_itself(): void
    {
        $this->assertTrue(ModuleRegistry::isEnabled('Quotes'));
        $this->assertDatabaseHas('permissions', ['name' => 'Quotes.list']);
        // every menu entry its manifest declares is a row (a module that lives only as a tab declares none)
        foreach (MenusSeeder::entries(ModuleRegistry::get('Quotes')) as $entry) {
            $this->assertDatabaseHas('menus', ['module_route' => "module:Quotes:{$entry['url']}"]);
        }
    }

    /**
     * The rules of a new Quote, one row each: both sides of every condition, and the value on the limit.
     * A row: what the create sends differently, the field it is refused on (null: it is saved), and the customer of a
     * Quote that is there already. A rule added to the module adds its rows here.
     */
    public static function newRecordCases(): array
    {
        return [
            'no customer' => [['customer' => ''], 'customer'],
            'a customer of 160 characters, the limit' => [['customer' => str_repeat('a', 160)], null],
            'a customer of 161 characters' => [['customer' => str_repeat('a', 161)], 'customer'],
            'a notes of 5000 characters, the limit' => [['notes' => str_repeat('a', 5000)], null],
            'a notes of 5001 characters' => [['notes' => str_repeat('a', 5001)], 'notes'],
        ];
    }

    #[DataProvider('newRecordCases')]
    public function test_a_new_record_follows_its_rules(array $sent, ?string $refusedOn, ?string $taken = null): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeUserIn($org, 'owner'), $org);
        if ($taken !== null) {
            $this->postJson('/api/quotes/create', ['customer' => $taken] + $this->fields($org), $as)->assertCreated();
        }
        $fields = $this->fields($org);
        $before = QuotesModel::query()->withoutGlobalScopes()->count();

        $answer = $this->postJson('/api/quotes/create', $sent + ['customer' => 'A Quote'] + $fields, $as);

        $refusedOn === null ? $answer->assertCreated() : $answer->assertStatus(422)->assertJsonValidationErrors($refusedOn);
        // the result, not the message: one more record, or none
        $this->assertSame($before + ($refusedOn === null ? 1 : 0), QuotesModel::query()->withoutGlobalScopes()->count());
    }

    public function test_an_owner_creates_lists_views_edits_and_deletes(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeUserIn($org, 'owner'), $org);

        $uuid = $this->postJson('/api/quotes/create', ['customer' => 'First Quote', 'is_admin' => true] + $this->fields($org), $as)
            ->assertCreated()->assertJsonPath('data.customer', 'First Quote')->json('data.uuid');

        $this->getJson('/api/quotes/list?filters[search][value]=First', $as)->assertOk()->assertJsonPath('data.data.0.uuid', $uuid);
        $csv = $this->get('/api/quotes/list/export?filters[search][value]=First', $as)->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8')->streamedContent();
        $this->assertStringContainsString('First Quote', $csv); // the list's view as a file
        $started = $this->post('/api/quotes/list/export', ['filters' => ['search' => ['value' => 'First']]], $as);
        if ($started->getStatusCode() === 202) { // POST: a run, made in the background (the queue runs it at once in tests), the same file
            $run = $this->getJson('/api/reports/runs/'.$started->json('data.uuid'), $as)->assertOk()->json('data');
            $this->assertSame('completed', $run['status'], (string) $run['error_message']);
            $this->assertSame($csv, $this->get("/api/reports/runs/{$run['uuid']}/download", $as)->assertOk()->streamedContent());
        } else { // no module keeps runs: the file at once
            $this->assertStringContainsString('First Quote', $started->assertOk()->streamedContent());
        }
        $this->getJson("/api/quotes/{$uuid}/view", $as)->assertOk()->assertJsonPath('data.customer', 'First Quote');
        $this->putJson("/api/quotes/{$uuid}/edit", ['customer' => 'Renamed'], $as)->assertOk()->assertJsonPath('data.customer', 'Renamed');
        $this->getJson("/api/quotes/{$uuid}/activity", $as)->assertOk();
        $this->postJson('/api/quotes/bulk-action', ['action' => 'unknown', 'ids' => [$uuid]], $as)->assertStatus(422);
        $this->getJson("/api/quotes/{$uuid}/delete/check", $as)->assertOk()->assertJsonPath('data.can_delete', true);
        $this->deleteJson("/api/quotes/{$uuid}/delete", [], $as)->assertOk();
        $this->getJson("/api/quotes/{$uuid}/view", $as)->assertNotFound();
    }

    public function test_a_viewer_is_refused_and_another_organization_sees_nothing(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $viewer = $this->makeUserIn($org, 'viewer');
        $uuid = $this->postJson('/api/quotes/create', ['customer' => 'Private'] + $this->fields($org), $this->as($this->makeUserIn($org, 'owner'), $org))->assertCreated()->json('data.uuid');

        $this->postJson('/api/quotes/create', ['customer' => 'Nope'], $this->as($viewer, $org))->assertForbidden();

        $other = $this->makeOrganization('Pwani Agro');
        $theirs = $this->as($this->makeUserIn($other, 'owner'), $other);
        $this->getJson('/api/quotes/list', $theirs)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson("/api/quotes/{$uuid}/view", $theirs)->assertNotFound();
    }
}
