<?php

namespace App\Modules\Kernel\System\Logs\Tests;

use App\Modules\Kernel\System\Logs\ErrorLogsModel;
use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** An error on a phone, reported before sign-in too, is found in Logs › Errors with the phone, its log and its request. */
class AppErrorsTest extends TestCase
{
    private const REPORT = [
        'area' => 'js', 'message' => "TypeError: Cannot read properties of undefined (reading 'uuid') at load app.js:1:2345 < app.js:1:99", 'times' => 3,
        'happened_at' => '2026-12-16T07:00:00Z', 'version' => '1.2.0', 'build' => '7', 'android' => '12', 'phone' => 'Telpo M1K', 'page' => 'tasks-view',
        'request_id' => '7f3c9a1e', 'log' => ['2026-12-16 10:00:00 W api GET /tasks/{id}/view 500 340 ms, request 7f3c9a1e'],
    ];

    public function test_a_reported_error_is_read_in_the_logs(): void
    {
        $requests = RequestLogsModel::query()->count();
        $this->postJson('/api/app-errors', self::REPORT)->assertStatus(201);
        $this->assertSame($requests, RequestLogsModel::query()->count(), 'the phone\'s log is not kept a second time in the request log');

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
        $row = ErrorLogsModel::query()->where('module', 'Phone app')->sole();
        $error = $this->getJson("/api/logs/errors/{$row->uuid}/view")->assertOk()->json('data');
        $this->assertSame("TypeError: Cannot read properties of undefined (reading 'uuid')", $error['message']);
        $this->assertSame("load app.js:1:2345\napp.js:1:99", $error['stack_trace']);
        $this->assertSame('7f3c9a1e', $error['request_id']);
        $this->assertSame(['1.2.0', 'Telpo M1K', 3, self::REPORT['log']], [$error['context']['phone_app']['version'], $error['context']['phone_app']['phone'], $error['context']['phone_app']['times'], $error['context']['phone_app']['log']]);
    }

    public function test_the_open_address_takes_only_a_report(): void
    {
        $this->postJson('/api/app-errors', ['log' => array_fill(0, 201, 'x')] + self::REPORT)->assertStatus(422);
        $this->postJson('/api/app-errors', ['area' => '<script>', 'request_id' => "x'"] + self::REPORT)->assertStatus(422)->assertJsonValidationErrors(['area', 'request_id']);
        $this->assertSame(0, ErrorLogsModel::query()->where('module', 'Phone app')->count());
    }
}
