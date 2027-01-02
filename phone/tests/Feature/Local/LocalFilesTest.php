<?php

namespace Tests\Feature\Local;

use App\Local\LocalFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A media column on the phone: a photo is kept here as `local:<id>`; in sync mode the record goes without it and the file follows
 * as an `attach` change (a newer photo replaces the one still waiting); once the server has it the file is let go and the
 * record holds the server's uuid. With no server the file stays, and a backup carries it.
 */
class LocalFilesTest extends TestCase
{
    use RefreshDatabase;

    private function file(string $text = 'jpeg-bytes'): string
    {
        return $this->postJson('/api/local/files', ['name' => 'photo.jpg', 'mime' => 'image/jpeg', 'data' => base64_encode($text)])->assertCreated()->json('data.ref');
    }

    private function save(array $record, ?string $id = null): array
    {
        return $this->postJson('/api/local/MadeUps/save', ['record' => $record, 'id' => $id])->assertSuccessful()->json('data');
    }

    public function test_a_file_is_kept_here_and_served_back(): void
    {
        config(['local.mode' => 'phone']);
        $ref = $this->file('hello');
        $this->assertMatchesRegularExpression('/^local:[0-9a-z]{26}$/', $ref);
        $this->get('/api/local/files/'.substr($ref, 6))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertContent('hello');
        $this->get('/api/local/files/'.str_repeat('0', 26))->assertNotFound();
    }

    public function test_in_sync_mode_the_record_goes_first_and_its_file_after(): void
    {
        config(['local.mode' => 'sync']);
        $first = $this->file('one');
        $note = $this->save(['name' => 'Site visit', 'photo' => $first]);
        $this->assertSame($first, $note['photo']); // the phone shows its own copy meanwhile

        $second = $this->file('two'); // retaken before it went: the newer one replaces the one waiting
        $this->save(['name' => 'Site visit', 'photo' => $second], $note['uuid']);
        $this->get('/api/local/files/'.substr($first, 6))->assertNotFound();

        $out = $this->getJson('/api/local/sync/outbox')->assertOk()->json('data.changes');
        $this->assertSame(['create'], array_column($out, 'op'));
        $this->assertArrayNotHasKey('photo', $out[0]['record']);
        $waiting = $this->getJson('/api/local/sync/state')->json('data.waiting');
        $this->assertSame(['attach', 'Site visit'], [$waiting[2]['op'], $waiting[2]['title']]); // named by its record, not its column

        $server = ['uuid' => $note['uuid'], 'id' => 9, 'name' => 'Site visit', 'photo' => 'media-uuid-1', 'version' => 3];
        $this->postJson('/api/local/sync/results', ['results' => [['key' => $out[0]['key'], 'status' => 'done', 'record' => ['photo' => null, 'version' => 1] + $server]]])->assertOk();
        $out = $this->getJson('/api/local/sync/outbox')->assertOk()->json('data.changes');
        $this->assertSame(['edit', 'attach'], array_column($out, 'op')); // the file needs no version, so it goes with the edit
        $this->assertArrayNotHasKey('photo', $out[0]['record']);
        $this->assertSame(['photo', 'two'], [$out[1]['name'], base64_decode($out[1]['file']['data'])]);
        $this->postJson('/api/local/sync/results', ['results' => array_map(fn ($c) => ['key' => $c['key'], 'status' => 'done', 'record' => $server], $out)])->assertOk();
        $this->assertSame('media-uuid-1', $this->getJson("/api/local/MadeUps/{$note['uuid']}/view")->json('data.photo'));
        $this->get('/api/local/files/'.substr($second, 6))->assertNotFound(); // the server has it now
        $this->assertSame([], $this->getJson('/api/local/sync/outbox')->json('data.changes'));
    }

    public function test_with_no_server_a_backup_carries_the_files(): void
    {
        config(['local.mode' => 'phone', 'app.name' => 'Example Tasks']);
        $ref = $this->file('kept');
        $this->save(['name' => 'Site visit', 'photo' => $ref]);
        $made = $this->postJson('/api/local/backup')->assertOk()->json('data');
        $backup = $this->get($made['url'])->assertOk()->streamedContent();
        $this->assertSame('kept', base64_decode(json_decode($backup, true)['files'][1]['data']));

        $this->postJson('/api/local/files', ['name' => 'x.jpg', 'mime' => 'image/jpeg', 'data' => base64_encode('other')]);
        $upload = UploadedFile::fake()->createWithContent('backup.json', $backup);
        $this->post('/api/local/restore', ['file' => $upload], ['Accept' => 'application/json'])->assertOk();
        $this->get('/api/local/files/'.substr($ref, 6))->assertOk()->assertContent('kept');
    }

    public function test_a_large_file_comes_and_goes_in_pieces_and_is_whole(): void
    {
        $bytes = random_bytes(3000);
        $at = '/api/local/pieces/'.Str::uuid();
        $put = fn (int $from, int $length) => $this->postJson($at, ['at' => $from, 'data' => base64_encode(substr($bytes, $from, $length))]);
        $done = fn (int $size = 3000) => $this->postJson("{$at}/done", ['name' => 'voice.m4a', 'mime' => 'audio/mp4', 'size' => $size]);

        $put(0, 1000)->assertOk();
        $put(2000, 1000)->assertStatus(422); // one in between is missing
        $done()->assertStatus(422);
        $put(1000, 1000)->assertOk();
        $put(1000, 1000)->assertOk(); // the answer was lost, so it is sent again
        $put(2000, 1000)->assertOk();
        $done(50 * 1024 * 1024 + 1)->assertStatus(422);
        $id = substr($done()->assertCreated()->json('data.ref'), strlen(LocalFiles::PREFIX));
        $done()->assertStatus(422); // nothing of it is left behind

        $part = fn (int $from) => $this->get("/api/local/files/{$id}/part?at={$from}")->assertOk();
        $this->assertSame([$bytes, substr($bytes, 2990), ''], [$part(0)->getContent(), $part(2990)->getContent(), $part(3000)->getContent()]);
        $this->assertStringStartsWith('audio/mp4', (string) $part(0)->headers->get('Content-Type'));
    }
}
