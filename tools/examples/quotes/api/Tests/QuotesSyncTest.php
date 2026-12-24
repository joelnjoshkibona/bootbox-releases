<?php

namespace App\Modules\Custom\Work\Quotes\Tests;

use App\Modules\Custom\Work\Products\ProductsModel;
use App\Modules\Custom\Work\Quotes\QuotesModel;
use Illuminate\Support\Str;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Quotes on a phone in sync mode: a change made offline arrives once, and the feed sends it back. */
class QuotesSyncTest extends TestCase
{
    use WorksInOrganizations;

    /** The offline record's fields beyond its name, in $org (related records are made there). */
    private function fields($org): array
    {
        return [
            'valid_until' => '2030-01-15',
            'notes' => 'Hello',
            'lines' => [['id' => 'l1', 'item_id' => ProductsModel::factory()->create(['organization_id' => $org->id])->id, 'qty' => 2, 'price' => '10.50']],
        ];
    }

    public function test_a_phone_pushes_a_new_record_once_and_reads_it_in_the_feed(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $id = (string) Str::ulid();
        $change = ['key' => 'phone-1', 'module' => 'Quotes', 'op' => 'create', 'id' => $id, 'record' => ['customer' => 'Made offline'] + $this->fields($org)];

        $this->postJson('/api/sync/push', ['changes' => [$change]], $as)->assertOk()->assertJsonPath('data.results.0.status', 'done');
        $this->postJson('/api/sync/push', ['changes' => [$change]], $as)->assertOk()->assertJsonPath('data.results.0.status', 'done');
        $this->assertSame(1, QuotesModel::query()->count());

        $feed = $this->getJson('/api/sync/changes?modules=Quotes', $as)->assertOk()->json('data.changes');
        $this->assertSame([[$id, 'upsert', 1]], array_map(fn ($c) => [$c['id'], $c['op'], $c['version']], $feed));
    }
}
