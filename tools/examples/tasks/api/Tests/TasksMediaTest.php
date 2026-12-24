<?php

namespace App\Modules\Custom\Work\Tasks\Tests;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\Content\Media\MediaModel;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * a task's photo is a file in the Media library: sent and read as its uuid, stored as photo_media_id; a file a task
 * uses cannot be deleted; another organization's file is refused; a phone sends its photo after the task (op attach).
 */
class TasksMediaTest extends TestCase
{
    use WorksInOrganizations;

    private function as($user, $org): array
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

        return $this->asMember($user, $org);
    }

    private function media($org): MediaModel
    {
        $media = MediaModel::factory()->create(['organization_id' => $org->id])->fresh();
        Storage::disk('local')->put($media->file_path, 'photo');

        return $media;
    }

    public function test_a_photo_is_linked_by_its_uuid_and_kept_while_used(): void
    {
        Storage::fake('local');
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeMember($org, 'owner'), $org);
        $photo = $this->media($org);

        $uuid = $this->postJson('/api/tasks/create', ['name' => 'Count the shelves', 'location_id' => $org->id, 'photo' => $photo->uuid], $as)
            ->assertCreated()->assertJsonPath('data.photo', $photo->uuid)->json('data.uuid');
        $this->assertSame($photo->id, (int) TasksModel::query()->where('uuid', $uuid)->value('photo_media_id'));
        $this->getJson("/api/tasks/{$uuid}/view", $as)->assertOk()->assertJsonPath('data.photo', $photo->uuid)->assertJsonMissingPath('data.photo_media_id');
        $this->getJson("/api/media/{$photo->uuid}/delete/check", $as)->assertOk()->assertJsonPath('data.can_delete', false);

        $other = $this->makeOrganization('Other Shop');
        $theirs = $this->media($other);
        $this->putJson("/api/tasks/{$uuid}/edit", ['photo' => $theirs->uuid], $as)->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->putJson("/api/tasks/{$uuid}/edit", ['photo' => null], $as)->assertOk()->assertJsonPath('data.photo', null);
        $this->getJson("/api/media/{$photo->uuid}/delete/check", $as)->assertOk()->assertJsonPath('data.can_delete', true);
    }

    public function test_a_phone_sends_its_photo_after_the_task(): void // a media column, sent by a phone in sync mode
    {
        Storage::fake('local');
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeMember($org, 'owner'), $org);
        $id = (string) Str::ulid();
        $png = base64_encode((string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $changes = [
            ['key' => 'k-create', 'module' => 'Tasks', 'op' => 'create', 'id' => $id, 'record' => ['name' => 'Made offline', 'location_id' => $org->id]],
            ['key' => 'k-attach', 'module' => 'Tasks', 'op' => 'attach', 'id' => $id, 'name' => 'photo', 'file' => ['name' => 'shelf.png', 'mime' => 'image/png', 'data' => $png]],
        ];
        $results = $this->postJson('/api/sync/push', ['changes' => $changes], $as)->assertOk()->json('data.results');
        $this->assertSame(['done', 'done'], array_column($results, 'status'));
        $media = MediaModel::query()->sole();
        $this->assertSame($media->uuid, $results[1]['record']['photo']); // the phone takes the server's copy: the uuid

        $again = $this->postJson('/api/sync/push', ['changes' => [$changes[1]]], $as)->assertOk()->json('data.results.0.status');
        $this->assertSame('done', $again);
        $this->assertSame(1, MediaModel::query()->count()); // sent twice, kept once
        $refused = $this->postJson('/api/sync/push', ['changes' => [['key' => 'k-bad', 'module' => 'Tasks', 'op' => 'attach', 'id' => $id, 'name' => 'name', 'file' => ['name' => 'x.png', 'data' => $png]]]], $as)->json('data.results.0');
        $this->assertSame(['refused', 'Tasks has no file column name.'], [$refused['status'], $refused['reason']]);
    }
}
