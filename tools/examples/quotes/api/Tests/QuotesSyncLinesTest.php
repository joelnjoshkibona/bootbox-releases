<?php

namespace App\Modules\Custom\Work\Quotes\Tests;

use App\Modules\Custom\Work\Products\ProductsModel;
use Illuminate\Support\Str;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * a quote made offline with its lines, linked to a product by its uuid (one made on the phone has no id yet); the
 * server keeps its own totals; the feed gives the quote back with its lines, each with its item, so the phone can name it.
 */
class QuotesSyncLinesTest extends TestCase
{
    use WorksInOrganizations;

    public function test_a_quote_pushed_with_lines_comes_back_with_its_items_and_the_servers_totals(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->asMember($this->makeMember($org, 'owner'), $org);
        $tea = ProductsModel::factory()->create(['organization_id' => $org->id, 'name' => 'Tea', 'price' => '1000.00'])->fresh(); // read back: the new instance has no uuid yet
        $id = (string) Str::ulid();
        $record = ['customer' => 'Made offline', 'total' => '1', 'lines' => [['id' => 'l1', 'item_id' => $tea->uuid, 'qty' => 2, 'price' => '1000', 'item' => ['name' => 'Tea']]]];

        $this->postJson('/api/sync/push', ['changes' => [['key' => 'k1', 'module' => 'Quotes', 'op' => 'create', 'id' => $id, 'record' => $record]]], $as)
            ->assertOk()->assertJsonPath('data.results.0.status', 'done'); // the phone's total is not a claim: the server works it out

        $quote = collect($this->getJson('/api/sync/changes?modules=Quotes', $as)->assertOk()->json('data.changes'))->firstWhere('id', $id)['record'];
        $this->assertSame(['2360.00', $tea->id, 'Tea'], [(string) $quote['total'], $quote['lines'][0]['item_id'], $quote['lines'][0]['item']['name']]);
    }
}
