<?php

namespace App\Modules\Kernel\Organizations\Organizations\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\OrganizationBackfill;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** files and assignments belong to one organization; another organization's never show up. */
class MediaAndUserLocationsOrganizationScopeTest extends TestCase
{
    use WorksInOrganizations;

    private $orgA;

    private $orgB;

    private UsersModel $ownerA;

    private UsersModel $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->orgA = $this->makeOrganization('Kilima Retail');
        $this->orgB = $this->makeOrganization('Pwani Agro Dealers');
        $this->ownerA = $this->makeUserIn($this->orgA, 'owner');
        $this->ownerB = $this->makeUserIn($this->orgB, 'owner');
    }

    private function mediaIn($organization, ?UsersModel $uploader = null): MediaModel
    {
        return CurrentOrganization::instance()->run($organization->id, fn () => MediaModel::factory()->create(['created_by_id' => ($uploader ?? $this->ownerA)->id])->fresh());
    }

    public function test_a_new_media_row_is_stamped_with_the_organization_of_the_request(): void
    {
        $response = $this->withHeaders($this->asUserIn($this->ownerB, $this->orgB))
            ->postJson('/api/media/create', ['file' => UploadedFile::fake()->create('notes.txt', 4, 'text/plain')]);

        $response->assertCreated();
        $this->assertSame($this->orgB->id, MediaModel::withoutGlobalScopes()->where('uuid', $response->json('data.uuid'))->value('organization_id'));
    }

    public function test_media_created_without_a_request_takes_the_uploaders_organization(): void
    {
        $media = CurrentOrganization::instance()->outside(fn () => MediaModel::factory()->create(['created_by_id' => $this->ownerB->id])->fresh());

        $this->assertSame($this->orgB->id, $media->organization_id);
    }

    public function test_another_organizations_files_are_not_listed_viewed_or_downloaded(): void
    {
        $mine = $this->mediaIn($this->orgA);
        $theirs = $this->mediaIn($this->orgB, $this->ownerB);
        $headers = $this->asUserIn($this->ownerA, $this->orgA);

        $uuids = array_column($this->withHeaders($headers)->getJson('/api/media/list?params[per_page]=100')->assertOk()->json('data.data'), 'uuid');
        $this->assertContains($mine->uuid, $uuids);
        $this->assertNotContains($theirs->uuid, $uuids);

        $this->withHeaders($headers)->getJson("/api/media/{$mine->uuid}/view")->assertOk();
        foreach (['view', 'info', 'download'] as $action) {
            $this->withHeaders($headers)->getJson("/api/media/{$theirs->uuid}/{$action}")->assertStatus(404);
        }
        $this->withHeaders($headers)->deleteJson("/api/media/{$theirs->uuid}/delete")->assertStatus(404);
        $this->assertNotNull(MediaModel::withoutGlobalScopes()->find($theirs->id));

        $selected = $this->withHeaders($headers)->getJson('/api/select/Media?label=original_name&'.http_build_query(['ids' => [$theirs->uuid, $mine->uuid]]))->assertOk()->json('data.selected');
        $this->assertSame([$mine->id], array_column($selected, 'id'));
    }

    public function test_the_backfill_gives_old_files_their_uploaders_organization(): void
    {
        $uploaded = $this->mediaIn($this->orgB, $this->ownerB);
        $orphan = $this->mediaIn($this->orgA, $this->ownerA);
        DB::table('media')->whereIn('id', [$uploaded->id, $orphan->id])->update(['organization_id' => null]);
        DB::table('media')->where('id', $orphan->id)->update(['created_by_id' => 999999]);

        OrganizationBackfill::run();

        $this->assertSame($this->orgB->id, (int) DB::table('media')->where('id', $uploaded->id)->value('organization_id'));
        $this->assertNotNull(DB::table('media')->where('id', $orphan->id)->value('organization_id'), 'an unknown uploader falls back to the first organization');
    }

    public function test_user_locations_list_and_view_show_only_the_current_organization(): void
    {
        // One user, assigned in both organizations.
        $both = $this->makeUserIn($this->orgA, 'viewer');
        $rowB = UserLocationsModel::create([
            'user_id' => $both->id, 'location_id' => $this->orgB->id, 'role_id' => UserLocationsModel::where('user_id', $both->id)->value('role_id'),
            'is_primary' => true, 'roles' => [], 'created_by_id' => UsersModel::SYSTEM,
        ])->fresh();
        $rowA = UserLocationsModel::where('user_id', $both->id)->where('location_id', $this->orgA->id)->first()->fresh();
        // The owner of A is also assigned in B, so B's rows are within "their locations".
        UserLocationsModel::create([
            'user_id' => $this->ownerA->id, 'location_id' => $this->orgB->id, 'role_id' => UserLocationsModel::where('user_id', $this->ownerA->id)->value('role_id'),
            'is_primary' => true, 'roles' => [], 'created_by_id' => UsersModel::SYSTEM,
        ]);
        $headers = $this->asUserIn($this->ownerA, $this->orgA);

        $listed = $this->withHeaders($headers)->getJson('/api/user-locations/list?params[per_page]=100')->assertOk()->json('data.data');
        $this->assertContains($rowA->uuid, array_column($listed, 'uuid'));
        $this->assertNotContains($rowB->uuid, array_column($listed, 'uuid'));
        foreach ($listed as $row) {
            $this->assertContains($row['location_id'], DB::table('locations')->where('organization_id', $this->orgA->id)->pluck('id')->all());
        }

        $this->withHeaders($headers)->getJson("/api/user-locations/{$rowA->uuid}/view")->assertOk();
        $this->assertGreaterThanOrEqual(400, $this->withHeaders($headers)->getJson("/api/user-locations/{$rowB->uuid}/view")->getStatusCode());

        $inB = $this->withHeaders($this->asUserIn($this->ownerA, $this->orgB))->getJson('/api/user-locations/list?params[per_page]=100')->assertOk()->json('data.data');
        $this->assertContains($rowB->uuid, array_column($inB, 'uuid'));
        $this->assertNotContains($rowA->uuid, array_column($inB, 'uuid'));
    }
}
