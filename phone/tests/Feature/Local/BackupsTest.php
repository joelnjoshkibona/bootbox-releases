<?php

namespace Tests\Feature\Local;

use App\Local\Backups;
use App\Local\LocalFiles;
use App\Local\Modules\OwnProbes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Native\Mobile\Facades\Share;
use Tests\TestCase;

require_once __DIR__.'/../../Support/LocalProbes.php';

/** On-the-phone mode: back up to a file, restore from one. */
class BackupsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['local.mode' => 'phone', 'app.name' => 'Example Tasks']);
    }

    public function test_a_backup_round_trips_and_is_shared_from_the_app(): void
    {
        $this->postJson('/api/local/MadeUps/save', ['record' => ['name' => 'Keep me']])->assertCreated();
        Share::shouldReceive('file')->once();
        $made = $this->postJson('/api/local/backup', ['share' => true])->assertOk()->json('data');
        $this->assertMatchesRegularExpression('/^example-tasks-backup-\d{8}-\d{6}\.json$/', $made['name']);
        $this->assertSame(1, $made['records']);
        $this->assertSame($made['made_at'], $this->getJson('/api/local/sync/state')->json('data.last_backup_at'));

        $file = $this->get($made['url'])->assertOk()->streamedContent();
        $this->postJson('/api/local/MadeUps/save', ['record' => ['name' => 'Made after the backup']])->assertCreated();

        $this->post('/api/local/restore', ['file' => UploadedFile::fake()->createWithContent('backup.json', $file)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.records', 1);
        $this->assertSame(['Keep me'], array_column($this->getJson('/api/local/MadeUps/list')->json('data.data'), 'name'));
    }

    public function test_a_module_with_its_own_table_is_backed_up_and_restored_through_it(): void
    {
        OwnProbes::$rows = [];
        $this->postJson('/api/local/OwnProbes/save', ['record' => ['name' => 'In its own table']])->assertCreated();
        $this->postJson('/api/local/MadeUps/save', ['record' => ['name' => 'In the store']])->assertCreated();
        $made = $this->postJson('/api/local/backup', ['share' => true])->assertOk()->json('data');
        $this->assertSame(2, $made['records']);
        $file = $this->get($made['url'])->assertOk()->streamedContent();

        OwnProbes::$rows = ['stray' => ['uuid' => 'stray', 'name' => 'Made after the backup']];
        $this->post('/api/local/restore', ['file' => UploadedFile::fake()->createWithContent('backup.json', $file)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.records', 2);
        $this->assertSame(['In its own table'], array_column(array_values(OwnProbes::$rows), 'name'));
        $this->assertSame(['In the store'], array_column($this->getJson('/api/local/MadeUps/list')->json('data.data'), 'name'));
    }

    public function test_a_file_that_is_not_a_backup_is_refused_and_changes_nothing(): void
    {
        $this->postJson('/api/local/MadeUps/save', ['record' => ['name' => 'Still here']])->assertCreated();
        $this->post('/api/local/restore', ['file' => UploadedFile::fake()->createWithContent('x.json', '{"hello":1}')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertCount(1, $this->getJson('/api/local/MadeUps/list')->json('data.data'));
        $this->get('/api/local/backup/..%2F..%2F.env')->assertNotFound();
    }

    public function test_backups_are_only_for_on_the_phone_mode(): void
    {
        config(['local.mode' => 'sync']);
        $this->postJson('/api/local/backup')->assertNotFound();
    }

    /** A backup of two records and a file of more than one part, as its bytes. */
    private function backup(string $bytes): string
    {
        OwnProbes::$rows = [];
        $ref = app(LocalFiles::class)->put('film.mp4', 'video/mp4', $bytes);
        $this->postJson('/api/local/MadeUps/save', ['record' => ['name' => "Two\nlines ],\"files\":[", 'file' => $ref]])->assertCreated();
        $this->postJson('/api/local/MadeUps/save', ['record' => ['name' => 'Another']])->assertCreated();

        return (string) file_get_contents(app(Backups::class)->make()['path']);
    }

    private function restore(string $backup): TestResponse
    {
        $key = (string) Str::uuid();
        foreach (str_split($backup, 4_000_000) as $i => $piece) {
            $this->postJson("/api/local/pieces/{$key}", ['at' => $i * 4_000_000, 'data' => base64_encode($piece)])->assertOk();
        }

        return $this->postJson('/api/local/restore', ['key' => $key, 'size' => strlen($backup)]);
    }

    public function test_a_large_backup_sent_in_pieces_brings_its_files_back_and_never_needs_them_in_memory(): void
    {
        $bytes = str_repeat(random_bytes(1024), 20 * 1024);
        $backup = $this->backup($bytes);
        $this->assertIsArray(json_decode($backup, true)); // it stays plain JSON
        $mine = app(LocalFiles::class)->put('mine.txt', 'text/plain', 'made after');
        DB::table('local_records')->delete();

        memory_reset_peak_usage();
        $before = memory_get_usage();
        app(Backups::class)->make();
        $this->assertLessThan(16 * 1024 * 1024, memory_get_peak_usage() - $before);

        $this->restore($backup)->assertOk()->assertJsonPath('data.records', 2);
        $rows = collect($this->getJson('/api/local/MadeUps/list')->json('data.data'));
        $this->assertEqualsCanonicalizing(['Another', "Two\nlines ],\"files\":["], $rows->pluck('name')->all());
        $this->assertTrue($bytes === app(LocalFiles::class)->get($rows->firstWhere('file', '!=', null)['file'])['bytes']);
        $this->assertNull(app(LocalFiles::class)->get($mine));
    }

    public function test_a_damaged_backup_changes_nothing(): void
    {
        $backup = $this->backup('film');
        $now = DB::table('local_records')->orderBy('id')->get()->toJson();
        foreach (['cut short' => substr($backup, 0, -5), 'a file without its part' => preg_replace('/^\{"id":"[^"]+","at".*\n/m', '', $backup), 'a record without its id' => str_replace('"module":"MadeUps","id"', '"module":"MadeUps","was"', $backup)] as $how => $broken) {
            $this->assertNotSame($backup, $broken, $how);
            $this->restore($broken)->assertStatus(422);
            $this->assertSame($now, DB::table('local_records')->orderBy('id')->get()->toJson(), $how);
            $this->assertSame('film', app(LocalFiles::class)->get('local:'.DB::table('local_files')->value('id'))['bytes'], $how);
            $this->assertSame([], glob(storage_path('app/local-files/*.new')), $how);
        }
    }

    public function test_a_backup_of_an_earlier_version_is_still_restored(): void
    {
        $id = '01hzzzzzzzzzzzzzzzzzzzzzzz';
        $old = json_encode(['format' => 1, 'app' => 'x', 'made_at' => 'x', 'records' => [['module' => 'MadeUps', 'id' => 'a', 'version' => null, 'data' => ['uuid' => 'a', 'name' => 'Old', 'file' => "local:{$id}"]]], 'files' => [['id' => $id, 'name' => 'a.txt', 'mime' => 'text/plain', 'data' => base64_encode('old file')]]], JSON_PRETTY_PRINT);

        $this->restore($old)->assertOk()->assertJsonPath('data.records', 1);
        $this->assertSame('old file', app(LocalFiles::class)->get("local:{$id}")['bytes']);
    }
}
