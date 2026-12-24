<?php

namespace App\Platform\Services\Tests;

use App\Platform\Services\ListServiceTrait;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * applySorting() must produce a **total** order, not just the order the caller asked for.
 *
 * The bug this pins down, found live on 2026-09-09: the default sort is `created_at desc`, and a
 * seeder writes hundreds of rows inside the same second. Ties in the sort column leave
 * LIMIT/OFFSET free to order the tied rows differently for each page, so a client paging through
 * the collection receives one row twice and never sees another. `/api/permissions/list` returned
 * 220 rows across three pages of which 219 were distinct — and `total` still said 220, which is
 * why it did not look like a failure. The row that never arrived was a permission no role could
 * then be granted, because it was not on the screen to tick.
 *
 * These assert the **shape of the ORDER BY**, deliberately, rather than paging through rows and
 * checking they are all distinct. A behavioral test is the one you reach for first and it does
 * not work here: whether tied rows come back in a different order per page is up to the database
 * and its chosen plan, and SQLite happens to return them in rowid order every time. Such a test
 * passes with the fix removed, which makes it worse than none. What is actually guaranteed is
 * that a sort ending in the primary key is a total order, so that is what is checked.
 */
class ListServiceTraitSortStabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $capsule = new Capsule;
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $capsule->setAsGlobal();
        $capsule->bootEloquent();
    }

    private function sortedSql(string $field, string $direction = 'desc'): string
    {
        $query = SortStabilityRow::query();

        $probe = new class
        {
            use ListServiceTrait;
        };
        $method = new ReflectionMethod($probe, 'applySorting');
        $method->setAccessible(true);
        $method->invoke($probe, $query, $field, $direction);

        return strtolower($query->toSql());
    }

    public function test_a_tied_sort_column_is_broken_by_the_primary_key(): void
    {
        // The exact default every list endpoint uses when the client names no sort.
        $this->assertStringContainsString(
            'order by "created_at" desc, "sort_stability_rows"."id" desc',
            $this->sortedSql('created_at', 'desc'),
            'without a trailing key the order is not total, and paging can repeat one row and skip another',
        );
    }

    public function test_the_requested_field_still_leads(): void
    {
        // The tie-breaker settles rows the caller's field leaves equal. It must never outrank it.
        $this->assertStringContainsString('order by "name" asc, "sort_stability_rows"."id" asc', $this->sortedSql('name', 'asc'));
    }

    public function test_the_tie_breaker_follows_the_requested_direction(): void
    {
        $this->assertStringContainsString('order by "name" desc, "sort_stability_rows"."id" desc', $this->sortedSql('name', 'desc'));
    }

    public function test_sorting_by_the_key_itself_is_not_ordered_by_it_twice(): void
    {
        $sql = $this->sortedSql('id', 'asc');

        $this->assertStringContainsString('order by "id" asc', $sql);
        $this->assertSame(1, substr_count($sql, '"id"'), 'the key was added a second time');
    }

    public function test_a_relationship_sort_is_also_made_total(): void
    {
        // `applySorting` routes a dotted field elsewhere; the tie-breaker still has to land, since
        // a related table's column ties at least as often as a local one.
        $this->assertStringContainsString('"sort_stability_rows"."id" desc', $this->sortedSql('other.name', 'desc'));
    }
}

class SortStabilityRow extends Model
{
    protected $table = 'sort_stability_rows';

    public $timestamps = false;
}
