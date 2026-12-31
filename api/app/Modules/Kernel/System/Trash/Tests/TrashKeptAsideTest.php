<?php

namespace App\Modules\Kernel\System\Trash\Tests;

use App\Modules\Kernel\System\Trash\Providers\TrashKeepsAsideProvider;
use App\Modules\Kernel\System\Trash\Services\TrashModuleResolver;
use App\Modules\Kernel\System\Trash\TrashKeptModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\KeptAsideDoubles\Ledgers\LedgersModel;
use Tests\Support\ProductRoleDoubles\ProductModules;
use Tests\TestCase;

/**
 * Records kept aside: a module whose table cannot carry a deleted mark says `"trash": { "keeps": "aside" }`. Its record
 * is really deleted, with the rows that point at it; the trash lists it, restores it as it was and deletes it for good
 * like any other.
 */
class TrashKeptAsideTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
        $this->createTestTable('ledgers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid');
            $table->string('name')->unique();
        });
        $this->createTestTable('ledger_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ledger_id');
            $table->integer('amount');
        });
        $this->declares(['keeps' => 'aside', 'with' => ['ledger_lines' => 'ledger_id']]);
        TrashKeepsAsideProvider::listen(['Ledgers']);
    }

    private function declares(array $trash): void
    {
        ProductModules::add('Ledgers', ['trash' => $trash], 'tests/Support/KeptAsideDoubles/Ledgers');
        $this->beforeApplicationDestroyed(fn () => ProductModules::reset());
    }

    private function ledger(string $name, array $amounts): LedgersModel
    {
        $ledger = LedgersModel::query()->create(['uuid' => (string) Str::uuid(), 'name' => $name]);
        DB::table('ledger_lines')->insert(array_map(fn (int $amount) => ['ledger_id' => $ledger->id, 'amount' => $amount], $amounts));

        return $ledger;
    }

    private function inTrash(): array
    {
        return collect($this->getJson('/api/trash/list')->assertOk()->json('data.data'))->where('module', 'Ledgers')->pluck('label')->all();
    }

    public function test_a_deleted_record_is_really_gone_listed_in_the_trash_and_comes_back_as_it_was(): void
    {
        $march = $this->ledger('March', [400, 600]);
        $this->ledger('April', [50]);

        $march->delete();

        $this->assertSame(['April'], DB::table('ledgers')->pluck('name')->all(), 'another system reading the table no longer sees it');
        $this->assertSame([50], DB::table('ledger_lines')->pluck('amount')->all());
        $this->assertSame(['March'], $this->inTrash());

        $this->postJson("/api/trash/ledgers/{$march->uuid}/restore")->assertOk();

        $this->assertSame($march->id, DB::table('ledgers')->where('uuid', $march->uuid)->value('id'));
        $this->assertEqualsCanonicalizing([400, 600], DB::table('ledger_lines')->where('ledger_id', $march->id)->pluck('amount')->all());
        $this->assertSame([], $this->inTrash());
        $this->assertSame(0, TrashKeptModel::withTrashed()->count());
    }

    public function test_one_whose_name_is_taken_meanwhile_stays_in_the_trash_and_says_why(): void
    {
        $march = $this->ledger('March', [400]);
        $march->delete();
        $this->ledger('March', [1]);

        $this->postJson("/api/trash/ledgers/{$march->uuid}/restore")
            ->assertStatus(422)
            ->assertJsonPath('message', __('messages.restore_value_taken'));

        $this->assertSame(['March'], $this->inTrash());
        $this->assertSame([1], DB::table('ledger_lines')->pluck('amount')->all(), 'nothing of it was written back');
    }

    public function test_deleted_for_good_by_hand_or_by_the_clean_up_the_copy_is_gone_too(): void
    {
        $march = $this->ledger('March', [400]);
        $april = $this->ledger('April', [50]);
        $march->delete();
        $april->delete();

        $this->deleteJson("/api/trash/ledgers/{$march->uuid}/force-delete")->assertOk();
        $this->assertSame(['April'], $this->inTrash());

        TrashKeptModel::withTrashed()->where('uuid', $april->uuid)->update(['deleted_at' => now()->subDays(31)]);
        $this->artisan('trash:purge')->assertSuccessful();

        $this->assertSame(0, TrashKeptModel::withTrashed()->count());
        $this->assertSame(0, DB::table('ledgers')->count());
    }

    #[DataProvider('declarations')]
    public function test_a_declaration_that_cannot_hold_fails_loudly(array $trash, string $says): void
    {
        $this->declares($trash);

        try {
            $found = implode(' ', TrashModuleResolver::missing());
        } catch (\LogicException $e) {
            $found = $e->getMessage();
        }

        $this->assertStringContainsString($says, $found);
    }

    public static function declarations(): array
    {
        return [
            'another way of keeping' => [['keeps' => 'beside'], 'trash.keeps is "aside" or left out'],
            'a table that is not there' => [['keeps' => 'aside', 'with' => ['ledger_rows' => 'ledger_id']], 'ledger_rows.ledger_id, which does not exist'],
            'a column that is not there' => [['keeps' => 'aside', 'with' => ['ledger_lines' => 'book_id']], 'ledger_lines.book_id, which does not exist'],
            'a keeper that is no keeper' => [['keeps' => 'aside', 'keeper' => LedgersModel::class], 'does not implement'],
        ];
    }
}
