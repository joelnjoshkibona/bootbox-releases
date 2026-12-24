<?php

namespace App\Modules\Kernel\System\Logs\Tests;

use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Regression coverage for RequestLoggingMiddleware::logRequest().
 *
 * Previously, any multipart/form-data request carrying an UploadedFile made
 * json_encode($request->all()) fail, binding a non-JSON scalar into the
 * `request_logs.payload` json column and turning the insert into a
 * QueryException (SQLSTATE[22032]) — which failed the very request being
 * logged. This suite proves a real multipart upload is logged successfully,
 * that `payload` is valid JSON, and that it carries file metadata (not raw
 * file content) for debugging.
 */
class RequestLoggingMiddlewareTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    public function test_a_request_answered_in_maintenance_mode_is_not_logged_and_does_not_fail(): void
    {
        $before = RequestLogsModel::query()->count();
        $this->artisan('down')->assertSuccessful();

        try {
            $this->getJson('/api/alerts/bell')->assertStatus(503);
        } finally {
            $this->artisan('up');
        }

        $this->assertSame($before, RequestLogsModel::query()->count());
    }

    /** A phone's error is found in the server's log by the id the phone gave its request. */
    public function test_a_request_is_logged_under_the_id_the_app_gave_it(): void
    {
        $this->withHeader('X-Request-ID', '7f3c9a1e')->postJson('/api/media/create', [])
            ->assertStatus(422)->assertHeader('X-Request-ID', '7f3c9a1e');
        $this->assertTrue(RequestLogsModel::query()->where('request_id', '7f3c9a1e')->exists());

        $forged = "x'; drop table";
        $given = $this->withHeader('X-Request-ID', $forged)->postJson('/api/media/create', [])->headers->get('X-Request-ID');
        $this->assertMatchesRegularExpression('/\A\d+\z/', (string) $given, 'anything but a plain id gets one of the server\'s');
        $this->assertFalse(RequestLogsModel::query()->where('request_id', $forged)->exists());
    }

    public function test_multipart_upload_is_logged_with_valid_json_payload(): void
    {
        $file = UploadedFile::fake()->image('avatar.png', 20, 20)->size(12);

        $response = $this->postJson('/api/media/create', ['file' => $file]);

        // The upload itself must succeed — the bug turned a 201 into a 500
        // at request-terminate time, after the response was already built.
        $response->assertStatus(201);

        $log = RequestLogsModel::query()
            ->where('route_name', 'like', '%media%')
            ->orWhere('url', 'like', '%/media/create%')
            ->latest('id')
            ->first();

        $this->assertNotNull($log, 'Expected the multipart upload to have been recorded in request_logs.');

        // `payload` is a json column — the raw attribute value must be a
        // syntactically valid JSON string (this is exactly what MySQL's
        // strict JSON validation would have rejected before the fix).
        $rawPayload = $log->getRawOriginal('payload');
        $decoded = json_decode($rawPayload, true);
        $this->assertSame(JSON_ERROR_NONE, json_last_error(), 'payload column must contain valid JSON.');

        $this->assertArrayHasKey('file', $decoded);
        $this->assertSame('uploaded_file', $decoded['file']['__type']);
        $this->assertSame('file', $decoded['file']['field'] ?? null);
    }

    public function test_uploaded_file_descriptor_contains_metadata_not_content(): void
    {
        $file = UploadedFile::fake()->image('photo.jpg', 10, 10)->size(8);

        $this->postJson('/api/media/create', ['file' => $file]);

        $log = RequestLogsModel::query()->latest('id')->first();
        $this->assertNotNull($log);

        $decoded = json_decode($log->getRawOriginal('payload'), true);
        $this->assertSame(JSON_ERROR_NONE, json_last_error());

        $fileDescriptor = $decoded['file'];
        $this->assertSame('file', $fileDescriptor['field']);
        $this->assertSame('photo.jpg', $fileDescriptor['original_name']);
        $this->assertSame('image/jpeg', $fileDescriptor['mime_type']);
        $this->assertIsInt($fileDescriptor['size_bytes']);

        // Never leak raw bytes into the log.
        $this->assertArrayNotHasKey('content', $fileDescriptor);
        $this->assertArrayNotHasKey('contents', $fileDescriptor);
        $this->assertArrayNotHasKey('tmp_name', $fileDescriptor);
    }
}
