<?php

namespace App\Platform\Rules\Tests;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Platform\Rules\UniqueTogether;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** No two records share a set of columns' values in an organization; an edit counts the record's own values. */
class UniqueTogetherTest extends TestCase
{
    use WorksInOrganizations;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('unique_together_probe', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->unsignedBigInteger('item_id');
            $table->unsignedBigInteger('price_list_id');
            $table->string('order_type')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('unique_together_probe');
        parent::tearDown();
    }

    private function passes(array $data, ?int $ignore = null): bool
    {
        $rule = new UniqueTogether('unique_together_probe', ['item_id', 'price_list_id', 'order_type'], $data, $ignore);

        return validator($data, ['item_id' => [$rule], 'price_list_id' => [$rule]])->passes();
    }

    public function test_a_set_is_used_once_per_organization_and_an_edit_counts_its_own_values(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $other = $this->makeOrganization('Other Shop');
        $row = fn (int $orgId, int $item, int $list, ?string $type) => DB::table('unique_together_probe')->insertGetId(['organization_id' => $orgId, 'item_id' => $item, 'price_list_id' => $list, 'order_type' => $type]);
        $first = $row($org->id, 1, 1, 'retail');
        $row($other->id, 1, 2, 'retail');

        CurrentOrganization::instance()->run($org, function () use ($first) {
            $this->assertFalse($this->passes(['item_id' => 1, 'price_list_id' => 1, 'order_type' => 'retail']));
            $this->assertTrue($this->passes(['item_id' => 1, 'price_list_id' => 1, 'order_type' => 'wholesale']));
            $this->assertTrue($this->passes(['item_id' => 1, 'price_list_id' => 2, 'order_type' => 'retail'])); // the other shop's
            $this->assertTrue($this->passes(['item_id' => 1, 'price_list_id' => 1, 'order_type' => 'retail'], $first)); // itself
            $second = DB::table('unique_together_probe')->insertGetId(['organization_id' => CurrentOrganization::instance()->id(), 'item_id' => 1, 'price_list_id' => 3, 'order_type' => 'retail']);
            $this->assertFalse($this->passes(['price_list_id' => 1], $second)); // moved onto the first's: its own item and type count
        });
    }
}
