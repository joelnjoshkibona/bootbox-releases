<?php

namespace App\Modules\Kernel\System\Trash\Tests;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\System\Trash\Services\TrashModuleResolver;
use App\Modules\Kernel\System\Trash\Services\TrashRecordsService;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\ApplicationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Trash: a facade over every module whose model soft-deletes (LocationTypes is the host module here).
 *
 *   GET    /api/trash/modules · /api/trash/list · /api/trash/{module}/list      Trash.list
 *   POST   /api/trash/{module}/{uuid}/restore · /api/trash/{module}/restore-bulk  Trash.restore
 *   DELETE /api/trash/{module}/{uuid}/force-delete · /api/trash/empty            Trash.purge
 *
 * A module's records also need that module's list permission and belong to the current organization; the developer
 * account sees every module and the shared rows.
 */
class TrashCrudTest extends TestCase
{
    use WorksInOrganizations;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    /** A location type of $org, deleted (optionally under one request id, as the deletes of one request are). */
    private function trashedTypeOf(LocationsModel $org, string $name, ?string $requestId = null): LocationTypesModel
    {
        return CurrentOrganization::instance()->run($org->id, function () use ($name, $requestId) {
            $type = LocationTypesModel::factory()->create(['name' => $name]);
            if ($requestId) {
                request()->headers->set('X-Request-ID', $requestId);
            }
            $type->delete();
            request()->headers->remove('X-Request-ID');

            return $type;
        });
    }

    public function test_can_list_trashable_modules_with_counts(): void
    {
        LocationTypesModel::factory()->count(2)->create()->each->delete();

        $response = $this->getJson('/api/trash/modules')->assertOk()->assertJson(['status' => true]);

        $entry = collect($response->json('data'))->firstWhere('key', 'LocationTypes');
        $this->assertNotNull($entry, 'LocationTypes should be reported as a trashable module');
        $this->assertSame(2, $entry['count']);
    }

    public function test_the_list_shows_every_module_with_who_deleted_and_the_days_left(): void
    {
        $old = LocationTypesModel::factory()->create(['name' => 'Old kiosk']);
        $old->delete();
        $old->forceFill(['deleted_at' => now()->subDays(26)])->saveQuietly();
        $new = LocationTypesModel::factory()->create(['name' => 'New depot']);
        $new->delete();
        LocationTypesModel::factory()->create(['name' => 'Still here']);

        $rows = collect($this->getJson('/api/trash/list')->assertOk()->json('data.data'));

        $this->assertSame(['New depot', 'Old kiosk'], $rows->where('module', 'LocationTypes')->pluck('label')->values()->all());
        $kiosk = $rows->firstWhere('uuid', $old->uuid);
        $this->assertSame(4, $kiosk['days_left']);
        $this->assertTrue($kiosk['warn']);
        $this->assertSame('Location Types', $kiosk['module_label']);
        $this->assertSame((int) UsersModel::DEVELOPER, $kiosk['deleted_by']['id']);
        $this->assertFalse($rows->firstWhere('uuid', $new->uuid)['warn']);

        $search = $this->getJson('/api/trash/list?'.http_build_query(['filters' => ['search' => ['operator' => 'contains', 'value' => 'kiosk']]]))->json('data.data');
        $this->assertSame(['Old kiosk'], array_column($search, 'label'));

        $byMe = $this->getJson('/api/trash/list?'.http_build_query(['filters' => ['deleted_by' => ['operator' => 'in', 'value' => [UsersModel::DEVELOPER]], 'deleted_at' => ['operator' => 'gte', 'value' => now()->subDay()->toDateString()]]]))->json('data.data');
        $this->assertSame(['New depot'], array_column(array_filter($byMe, fn ($r) => $r['module'] === 'LocationTypes'), 'label'));

        $soonest = $this->getJson('/api/trash/list?'.http_build_query(['params' => ['sort' => 'days_left', 'order' => 'asc']]))->json('data.data.0.uuid');
        $this->assertSame($old->uuid, $soonest);
    }

    public function test_can_list_trashed_records_for_a_module(): void
    {
        $trashed = LocationTypesModel::factory()->create();
        $trashed->delete();
        LocationTypesModel::factory()->create();

        $uuids = collect($this->getJson('/api/trash/location-types/list')->assertOk()->json('data.data'))->pluck('uuid');

        $this->assertSame([$trashed->uuid], $uuids->all());
    }

    public function test_an_unknown_module_is_not_found(): void
    {
        $this->getJson('/api/trash/not-a-real-module/list')->assertStatus(404)->assertJson(['status' => false]);
    }

    public function test_the_trash_needs_its_permissions(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $editor = $this->makeUserIn($org, 'editor');
        $type = $this->trashedTypeOf($org, 'Kiosk');
        $headers = $this->asUserIn($editor, $org);

        $this->getJson('/api/trash/list', $headers)->assertForbidden();
        $this->postJson("/api/trash/location-types/{$type->uuid}/restore", [], $headers)->assertForbidden();
        $this->deleteJson("/api/trash/location-types/{$type->uuid}/force-delete", [], $headers)->assertForbidden();
        $this->deleteJson('/api/trash/empty', [], $headers)->assertForbidden();
        $this->assertSoftDeleted('location_types', ['id' => $type->id]);
    }

    public function test_an_admin_sees_only_their_organizations_records(): void
    {
        $mine = $this->makeOrganization('Kilima Retail');
        $other = $this->makeOrganization('Other Org');
        $admin = $this->makeUserIn($mine, 'admin');
        $own = $this->trashedTypeOf($mine, 'Kiosk');
        $theirs = $this->trashedTypeOf($other, 'Depot');
        $shared = LocationTypesModel::factory()->create(['name' => 'Shared', 'organization_id' => null]);
        $shared->delete();
        $headers = $this->asUserIn($admin, $mine);

        $uuids = collect($this->getJson('/api/trash/list', $headers)->assertOk()->json('data.data'))->pluck('uuid');
        $this->assertTrue($uuids->contains($own->uuid));
        $this->assertFalse($uuids->contains($theirs->uuid));
        $this->assertFalse($uuids->contains($shared->uuid));

        $this->postJson("/api/trash/location-types/{$theirs->uuid}/restore", [], $headers)->assertNotFound();
        $this->deleteJson("/api/trash/location-types/{$shared->uuid}/force-delete", [], $headers)->assertNotFound();
        $this->postJson("/api/trash/location-types/{$own->uuid}/restore", [], $headers)->assertOk();
        $this->assertNotSoftDeleted('location_types', ['id' => $own->id]);
    }

    public function test_restore_puts_back_what_was_deleted_with_it(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $first = $this->trashedTypeOf($org, 'Kiosk', 'req-1');
        $second = $this->trashedTypeOf($org, 'Stall', 'req-1');
        $alone = $this->trashedTypeOf($org, 'Depot', 'req-2');
        $headers = $this->asUserIn($this->makeUserIn($org, 'admin'), $org);

        $row = collect($this->getJson('/api/trash/list', $headers)->json('data.data'))->firstWhere('uuid', $first->uuid);
        $this->assertSame([['module' => 'LocationTypes', 'module_label' => 'Location Types', 'count' => 1]], $row['with']);

        $this->postJson("/api/trash/location-types/{$first->uuid}/restore", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.uuid', $first->uuid)
            ->assertJsonPath('data.with.0.count', 1);

        $this->assertNotSoftDeleted('location_types', ['id' => $first->id]);
        $this->assertNotSoftDeleted('location_types', ['id' => $second->id]);
        $this->assertSoftDeleted('location_types', ['id' => $alone->id]);
    }

    public function test_restoring_a_nonexistent_trashed_record_returns_404(): void
    {
        $this->postJson('/api/trash/location-types/'.Str::uuid().'/restore')->assertNotFound()->assertJson(['status' => false]);
    }

    public function test_can_bulk_restore_trashed_records(): void
    {
        $one = LocationTypesModel::factory()->create();
        $two = LocationTypesModel::factory()->create();
        $one->delete();
        $two->delete();

        $this->postJson('/api/trash/location-types/restore-bulk', ['uuids' => [$one->uuid, $two->uuid]])
            ->assertOk()
            ->assertJsonPath('data.succeeded_count', 2)
            ->assertJsonPath('data.failed_count', 0);

        $this->assertNotSoftDeleted('location_types', ['id' => $one->id]);
        $this->assertNotSoftDeleted('location_types', ['id' => $two->id]);
    }

    public function test_bulk_restore_reports_partial_failure_for_unknown_uuid(): void
    {
        $trashed = LocationTypesModel::factory()->create();
        $trashed->delete();

        $this->postJson('/api/trash/location-types/restore-bulk', ['uuids' => [$trashed->uuid, (string) Str::uuid()]])
            ->assertStatus(207)
            ->assertJsonPath('data.succeeded_count', 1)
            ->assertJsonPath('data.failed_count', 1);
    }

    public function test_bulk_restore_without_uuids_returns_400(): void
    {
        $this->postJson('/api/trash/location-types/restore-bulk', ['uuids' => []])->assertStatus(400)->assertJson(['status' => false]);
    }

    public function test_an_admin_can_delete_for_good(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $admin = $this->makeUserIn($org, 'admin');
        $type = $this->trashedTypeOf($org, 'Kiosk');

        $this->deleteJson("/api/trash/location-types/{$type->uuid}/force-delete", [], $this->asUserIn($admin, $org))->assertOk();

        $this->assertDatabaseMissing('location_types', ['id' => $type->id]);
    }

    public function test_force_deleting_a_nonexistent_trashed_record_returns_404(): void
    {
        $this->deleteJson('/api/trash/location-types/'.Str::uuid().'/force-delete')->assertNotFound()->assertJson(['status' => false]);
    }

    public function test_empty_trash_deletes_only_what_the_caller_sees(): void
    {
        $mine = $this->makeOrganization('Kilima Retail');
        $other = $this->makeOrganization('Other Org');
        $admin = $this->makeUserIn($mine, 'admin');
        $own = $this->trashedTypeOf($mine, 'Kiosk');
        $theirs = $this->trashedTypeOf($other, 'Depot');

        $this->deleteJson('/api/trash/empty', [], $this->asUserIn($admin, $mine))->assertOk()->assertJsonPath('data.kept', 0);

        $this->assertDatabaseMissing('location_types', ['id' => $own->id]);
        $this->assertSoftDeleted('location_types', ['id' => $theirs->id]);
    }

    public function test_records_go_for_good_after_thirty_days(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $old = $this->trashedTypeOf($org, 'Kiosk');
        $old->forceFill(['deleted_at' => now()->subDays(31)])->saveQuietly();
        $recent = $this->trashedTypeOf($org, 'Stall');

        $this->artisan('trash:purge')->assertSuccessful();

        $this->assertDatabaseMissing('location_types', ['id' => $old->id]);
        $this->assertSoftDeleted('location_types', ['id' => $recent->id]);
    }

    public function test_a_module_that_refuses_a_restore_says_why_and_the_record_stays_in_the_trash(): void
    {
        $type = LocationTypesModel::factory()->create();
        $type->delete();
        LocationTypesModel::restoring(fn () => throw new ApplicationException('Its number is used by another record.'));

        $this->postJson("/api/trash/LocationTypes/{$type->uuid}/restore")->assertStatus(422)->assertJsonPath('message', 'Its number is used by another record.');
        $this->assertSoftDeleted($type);
        LocationTypesModel::flushEventListeners();
    }

    public function test_a_record_is_neither_restored_to_nor_saved_with_a_parent_in_the_trash(): void
    {
        [$parent, $child] = [LocationTypesModel::factory()->create(['name' => 'Shops']), LocationTypesModel::factory()->create(['name' => 'Kiosks'])];
        ModuleRegistry::flush();
        $all = ModuleRegistry::all();
        $all['LocationTypes']['manifest']['refers_to'] = ['LocationTypes' => ['location_types' => 'created_by_id']]; // any column that holds an id
        (new \ReflectionProperty(ModuleRegistry::class, 'all'))->setValue(null, $all);
        $child->forceFill(['created_by_id' => $parent->id])->saveQuietly();
        $child->delete();
        $parent->delete();
        $restore = fn ($type) => $this->postJson("/api/trash/LocationTypes/{$type->uuid}/restore");

        $restore($child)->assertStatus(422)->assertJsonPath('message', 'It belongs to "Shops", which is in the trash. Restore that first.');
        $this->assertSoftDeleted($child);
        $chosen = fn () => validator(['type' => $parent->id], ['type' => 'exists_in_org:location_types,id'])->passes();
        $this->assertFalse($chosen());

        $restore($parent)->assertOk();
        $restore($child)->assertOk();
        $this->assertTrue($chosen());
        ModuleRegistry::flush();
    }

    public function test_a_module_keeps_its_records_for_its_own_days_or_until_someone_deletes_them(): void
    {
        $old = LocationTypesModel::factory()->create(['name' => 'Old kiosk']);
        $old->delete();
        $old->forceFill(['deleted_at' => now()->subDays(400)])->saveQuietly();
        $days = fn () => collect($this->getJson('/api/trash/list')->assertOk()->json('data.data'))->firstWhere('uuid', $old->uuid);

        $this->keeps(['keep_days' => 500]);
        $this->assertSame([100, false], [$days()['days_left'], $days()['warn']]);

        $this->keeps(['keep_days' => null]);
        $this->assertSame([null, false], [$days()['days_left'], $days()['warn']]);
        $this->assertSame(1, $this->getJson('/api/trash/list')->json('data.kept_until_deleted'));
        $this->artisan('trash:purge')->assertSuccessful();
        $this->deleteJson('/api/trash/empty')->assertOk()->assertJsonPath('data.kept_until_deleted', 1);
        $this->assertNotNull(LocationTypesModel::withTrashed()->find($old->id), 'kept until deleted: neither the clean-up nor Empty trash takes it');

        $this->deleteJson("/api/trash/location-types/{$old->uuid}/force-delete")->assertOk();
        $this->assertNull(LocationTypesModel::withTrashed()->find($old->id));

        $this->keeps(['keep_days' => 0]);
        $this->expectExceptionMessage('trash.keep_days is a number of days');
        app(TrashRecordsService::class)->keepDays('LocationTypes');
    }

    public function test_what_the_modules_declare_about_their_trash_holds(): void
    {
        foreach (array_keys(ModuleRegistry::enabled()) as $key) {
            app(TrashRecordsService::class)->keepDays($key);
        }

        $this->assertSame([], TrashModuleResolver::missing());
    }

    public function test_a_restored_location_is_back_under_its_parent(): void
    {
        $org = $this->makeOrganization('Kilima North');
        $branch = $this->makeBranch($org, 'Mbeya Kiosk');
        $under = fn () => DB::table(LocationsModel::CLOSURE_TABLE)->where(['ancestor_id' => $org->id, 'descendant_id' => $branch->id])->exists();
        $this->assertTrue($under());

        CurrentOrganization::instance()->run($org->id, fn () => $branch->delete());
        $this->assertFalse($under());

        $this->withHeaders(['X-Organization' => $org->slug])->postJson("/api/trash/locations/{$branch->uuid}/restore")->assertOk();
        $this->assertTrue($under(), 'a restored location is under its organization again, so its users can open it');
    }

    /** What LocationTypes' module.json says under "trash", for this test. */
    private function keeps(array $trash): void
    {
        (new class extends ModuleRegistry
        {
            public static function say(array $trash): void
            {
                self::all();
                self::$all['LocationTypes']['manifest']['trash'] = $trash;
            }
        })::say($trash);
        $this->beforeApplicationDestroyed(fn () => ModuleRegistry::flush());
    }
}
