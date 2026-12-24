<?php

namespace Tests\Feature\Local;

use App\Local\Modules\OwnProbes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        $this->postJson('/api/local/Notes/save', ['record' => ['name' => 'Keep me']])->assertCreated();
        Share::shouldReceive('file')->once();
        $made = $this->postJson('/api/local/backup', ['share' => true])->assertOk()->json('data');
        $this->assertMatchesRegularExpression('/^example-tasks-backup-\d{8}-\d{6}\.json$/', $made['name']);
        $this->assertSame(1, $made['records']);
        $this->assertSame($made['made_at'], $this->getJson('/api/local/sync/state')->json('data.last_backup_at'));

        $file = $this->get($made['url'])->assertOk()->streamedContent();
        $this->postJson('/api/local/Notes/save', ['record' => ['name' => 'Made after the backup']])->assertCreated();

        $this->post('/api/local/restore', ['file' => UploadedFile::fake()->createWithContent('backup.json', $file)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.records', 1);
        $this->assertSame(['Keep me'], array_column($this->getJson('/api/local/Notes/list')->json('data.data'), 'name'));
    }

    public function test_a_module_with_its_own_table_is_backed_up_and_restored_through_it(): void
    {
        OwnProbes::$rows = [];
        $this->postJson('/api/local/OwnProbes/save', ['record' => ['name' => 'In its own table']])->assertCreated();
        $this->postJson('/api/local/Notes/save', ['record' => ['name' => 'In the store']])->assertCreated();
        $made = $this->postJson('/api/local/backup', ['share' => true])->assertOk()->json('data');
        $this->assertSame(2, $made['records']);
        $file = $this->get($made['url'])->assertOk()->streamedContent();

        OwnProbes::$rows = ['stray' => ['uuid' => 'stray', 'name' => 'Made after the backup']];
        $this->post('/api/local/restore', ['file' => UploadedFile::fake()->createWithContent('backup.json', $file)], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.records', 2);
        $this->assertSame(['In its own table'], array_column(array_values(OwnProbes::$rows), 'name'));
        $this->assertSame(['In the store'], array_column($this->getJson('/api/local/Notes/list')->json('data.data'), 'name'));
    }

    public function test_a_file_that_is_not_a_backup_is_refused_and_changes_nothing(): void
    {
        $this->postJson('/api/local/Notes/save', ['record' => ['name' => 'Still here']])->assertCreated();
        $this->post('/api/local/restore', ['file' => UploadedFile::fake()->createWithContent('x.json', '{"hello":1}')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertCount(1, $this->getJson('/api/local/Notes/list')->json('data.data'));
        $this->get('/api/local/backup/..%2F..%2F.env')->assertNotFound();
    }

    public function test_backups_are_only_for_on_the_phone_mode(): void
    {
        config(['local.mode' => 'sync']);
        $this->postJson('/api/local/backup')->assertNotFound();
    }
}
