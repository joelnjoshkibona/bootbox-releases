<?php

namespace App\Modules\Custom\Work\Quotes\Tests;

use App\Modules\Custom\Work\Products\ProductsModel;
use App\Modules\Custom\Work\Quotes\QuotesLineModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** a quote and its lines are one save; the server works out the totals; the lines are locked once it is sent. */
class QuotesLinesTest extends TestCase
{
    use WorksInOrganizations;

    private function as($user, $org): array
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

        return $this->asMember($user, $org);
    }

    private function product($org, string $name, string $price): int
    {
        return ProductsModel::factory()->create(['organization_id' => $org->id, 'name' => $name, 'price' => $price])->id;
    }

    /** @return array<string, int> */
    private function statuses(array $as): array
    {
        return array_column($this->getJson('/api/workflow-statuses?workflow=quote', $as)->assertOk()->json('data'), 'id', 'code');
    }

    public function test_a_quote_and_its_lines_are_one_save_and_the_server_works_out_the_totals(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeMember($org, 'owner'), $org);
        $tea = $this->product($org, 'Tea', '1000.00');
        $rice = $this->product($org, 'Rice', '2500.00');

        // 2 × 1000 + 18% = 2360; 1 × 2500 − 10% = 2250 + 18% = 2655; total 5015
        $quote = $this->postJson('/api/quotes/create', ['customer' => 'Amina Juma', 'number' => 'MINE-1', 'total' => 5015, 'lines' => [
            ['id' => 'a', 'item_id' => $tea, 'qty' => 2, 'price' => 1000],
            ['id' => 'b', 'item_id' => $rice, 'qty' => 1, 'price' => 2500, 'disc' => 10, 'vat' => 18],
        ]], $as)->assertCreated()->json('data');
        $this->assertMatchesRegularExpression('/^QT-\d{4}-0001$/', $quote['number']); // made by the server, never taken from the request
        $this->assertSame(['4250.00', '765.00', '5015.00'], [$quote['subtotal'], $quote['tax'], $quote['total']]);

        $view = $this->getJson("/api/quotes/{$quote['uuid']}/view", $as)->assertOk()->json('data');
        $this->assertSame(['Tea', 'Rice'], array_column(array_column($view['lines'], 'item'), 'name'));
        [$first, $second] = $view['lines'];

        // an edit keeps the first line (changed), drops the second and adds one
        $this->putJson("/api/quotes/{$quote['uuid']}/edit", ['lines' => [
            ['id' => $first['uuid'], 'uuid' => $first['uuid'], 'item_id' => $tea, 'qty' => 3, 'price' => 1000],
            ['id' => 'c', 'item_id' => $rice, 'qty' => 1, 'price' => 2500],
        ]], $as)->assertOk()->assertJsonPath('data.total', '6490.00');
        $lines = $this->getJson("/api/quotes/{$quote['uuid']}/view", $as)->json('data.lines');
        $this->assertSame([$first['uuid'], '3.000'], [$lines[0]['uuid'], $lines[0]['qty']]);
        $this->assertNotContains($second['uuid'], array_column($lines, 'uuid'));
        $this->assertSoftDeleted('quote_lines', ['uuid' => $second['uuid']]);

        // a status change alone leaves the lines as they are
        $this->putJson("/api/quotes/{$quote['uuid']}/edit", ['notes' => 'Call first'], $as)->assertOk()->assertJsonPath('data.total', '6490.00');
        $this->assertCount(2, $this->getJson("/api/quotes/{$quote['uuid']}/view", $as)->json('data.lines'));
    }

    public function test_a_wrong_total_is_a_409_and_a_bad_line_is_named_by_its_id(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeMember($org, 'owner'), $org);
        $tea = $this->product($org, 'Tea', '1000.00');

        $this->postJson('/api/quotes/create', ['customer' => 'Amina', 'total' => 1, 'lines' => [['id' => 'a', 'item_id' => $tea, 'qty' => 1, 'price' => 1000]]], $as)
            ->assertStatus(409)->assertJsonPath('data.totals.total', 1180);
        $this->postJson('/api/quotes/create', ['customer' => 'Amina', 'lines' => [['id' => 'x7', 'item_id' => $tea, 'qty' => 0, 'price' => 1000]]], $as)
            ->assertStatus(422)->assertJsonValidationErrors('lines.x7.qty');
        $this->postJson('/api/quotes/create', ['customer' => 'Amina'], $as)->assertStatus(422)->assertJsonValidationErrors('lines');
        $this->assertSame(0, QuotesLineModel::query()->count());

        // another organization's product is not one of these
        $other = $this->makeOrganization('Pwani Agro');
        $theirs = $this->product($other, 'Their tea', '1.00');
        $this->postJson('/api/quotes/create', ['customer' => 'Amina', 'lines' => [['id' => 'a', 'item_id' => $theirs, 'qty' => 1, 'price' => 1]]], $as)
            ->assertStatus(422)->assertJsonValidationErrors('lines.a.item_id');
    }

    public function test_once_sent_its_lines_are_locked_and_deleting_it_takes_them_too(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeMember($org, 'owner'), $org);
        $tea = $this->product($org, 'Tea', '1000.00');
        $s = $this->statuses($as);
        $uuid = $this->postJson('/api/quotes/create', ['customer' => 'Amina', 'lines' => [['id' => 'a', 'item_id' => $tea, 'qty' => 1, 'price' => 1000]]], $as)->assertCreated()->json('data.uuid');
        $line = $this->getJson("/api/quotes/{$uuid}/view", $as)->json('data.lines.0.uuid');

        // the lines and the status in one edit: the lock is the status it had
        $this->putJson("/api/quotes/{$uuid}/edit", ['quote_status_id' => $s['sent'], 'lines' => [['id' => $line, 'uuid' => $line, 'item_id' => $tea, 'qty' => 2, 'price' => 1000]]], $as)->assertOk();
        $this->putJson("/api/quotes/{$uuid}/edit", ['lines' => [['id' => $line, 'uuid' => $line, 'item_id' => $tea, 'qty' => 5, 'price' => 1000]]], $as)
            ->assertStatus(422)->assertJsonPath('message', 'The lines can be changed only while it is draft.');
        $this->assertSame('2.000', $this->getJson("/api/quotes/{$uuid}/view", $as)->json('data.lines.0.qty'));

        $this->deleteJson("/api/quotes/{$uuid}/delete", [], $as)->assertOk();
        $this->assertSoftDeleted('quote_lines', ['uuid' => $line]);
    }

    public function test_one_create_or_edit_is_one_version_lines_and_all(): void // what a phone's sync compares
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeMember($org, 'owner'), $org);
        $tea = $this->product($org, 'Tea', '1000.00');
        $quote = $this->postJson('/api/quotes/create', ['customer' => 'Amina', 'lines' => [['id' => 'a', 'item_id' => $tea, 'qty' => 1, 'price' => 1000]]], $as)->assertCreated();
        $uuid = $quote->json('data.uuid');
        $this->assertSame(1, $quote->json('data.version'));
        $line = QuotesLineModel::query()->sole();

        // the lines alone changed: one version
        $edited = $this->putJson("/api/quotes/{$uuid}/edit", ['lines' => [['id' => 'a', 'uuid' => $line->uuid, 'item_id' => $tea, 'qty' => 3, 'price' => 1000]]], $this->as($this->makeMember($org, 'owner'), $org))->assertOk();
        $this->assertSame([2, '3540.00'], [$edited->json('data.version'), (string) $edited->json('data.total')]);
        // the header and its lines: one version too
        $both = $this->putJson("/api/quotes/{$uuid}/edit", ['customer' => 'Amina Juma', 'lines' => [['id' => 'a', 'uuid' => $line->uuid, 'item_id' => $tea, 'qty' => 2, 'price' => 1000]]], $this->as($this->makeMember($org, 'owner'), $org))->assertOk();
        $this->assertSame(3, $both->json('data.version'));
    }

    public function test_a_change_that_waits_shows_each_line_and_the_total(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $admin = $this->makeMember($org, 'admin');
        $tea = $this->product($org, 'Tea', '1000.00');
        $rice = $this->product($org, 'Rice', '2500.00');
        $quote = $this->postJson('/api/quotes/create', ['customer' => 'Amina Juma', 'lines' => [['id' => 'a', 'item_id' => $tea, 'qty' => 2, 'price' => 1000]]], $this->as($owner, $org))->assertCreated()->json('data');
        $line = $this->getJson("/api/quotes/{$quote['uuid']}/view", $this->as($owner, $org))->json('data.lines.0');
        $this->postJson('/api/request-types/actions/Quotes.edit/active', ['active' => true], $this->as($owner, $org))->assertOk();

        $lines = ['lines' => [['id' => 'a', 'uuid' => $line['uuid'], 'item_id' => $tea, 'qty' => 3, 'price' => 1000], ['id' => 'b', 'item_id' => $rice, 'qty' => 1, 'price' => 2500]], 'total' => 6490];
        $held = $this->putJson("/api/quotes/{$quote['uuid']}/edit", $lines, $this->as($admin, $org))->assertStatus(409)->json('data.changes');
        $this->assertSame([
            ['label' => 'Line 1', 'was' => 'Tea, Qty 2, Unit price 1,000', 'now' => 'Tea, Qty 3, Unit price 1,000'],
            ['label' => 'Line 2', 'was' => null, 'now' => 'Rice, Qty 1, Unit price 2,500'],
            ['label' => 'Total', 'was' => '2,360.00', 'now' => '6,490.00'],
        ], $held);
        $request = $this->putJson("/api/quotes/{$quote['uuid']}/edit", $lines + ['_approval' => ['note' => '']], $this->as($admin, $org))->assertStatus(202)->json('data.approval_request.uuid');
        $this->assertSame(1, QuotesLineModel::query()->count());
        $this->postJson("/api/requests/{$request}/act", ['decision' => 'approve'], $this->as($owner, $org))->assertOk()->assertJsonPath('data.not_run_reason', null);
        $this->assertSame('6490.00', $this->getJson("/api/quotes/{$quote['uuid']}/view", $this->as($owner, $org))->json('data.total'));
    }

    public function test_lines_put_in_another_order_wait_and_the_same_lines_do_not(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $admin = $this->makeMember($org, 'admin');
        $tea = $this->product($org, 'Tea', '1000.00');
        $quote = $this->postJson('/api/quotes/create', ['customer' => 'Amina Juma', 'lines' => [['id' => 'a', 'item_id' => $tea, 'qty' => 2, 'price' => 1000], ['id' => 'b', 'item_id' => $tea, 'qty' => 1, 'price' => 1000]]], $this->as($owner, $org))->assertCreated()->json('data');
        $lines = array_map(fn ($l) => ['id' => $l['uuid']] + array_intersect_key($l, array_flip(['uuid', 'item_id', 'qty', 'price', 'disc', 'vat'])), $this->getJson("/api/quotes/{$quote['uuid']}/view", $this->as($owner, $org))->json('data.lines'));
        $this->postJson('/api/request-types/actions/Quotes.edit/active', ['active' => true], $this->as($owner, $org))->assertOk();
        $edit = fn (array $l) => $this->putJson("/api/quotes/{$quote['uuid']}/edit", ['lines' => $l], $this->as($admin, $org));

        $edit([['disc' => 0, 'vat' => 0] + $lines[0], $lines[1]])->assertStatus(409); // no VAT, where it was the usual rate
        $edit(array_reverse($lines))->assertStatus(409)->assertJsonPath('data.changes.0', ['label' => 'Order of the lines', 'was' => '1, 2', 'now' => '2, 1']);
        $edit($lines)->assertOk();
    }
}
