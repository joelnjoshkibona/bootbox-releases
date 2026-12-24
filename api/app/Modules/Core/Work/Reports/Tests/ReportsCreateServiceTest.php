<?php

namespace App\Modules\Core\Work\Reports\Tests;

use App\Modules\Core\Work\Reports\Jobs\GenerateReportJob;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Queue;

/**
 * Only `type` + `params` are ever client-supplied -- status/media_id/
 * error_message/requested_by_id are server-controlled (see
 * ReportsCreateService's own docblock), so this diverges from the
 * generator's default CRUD test shape on purpose.
 */
class ReportsCreateServiceTest extends ReportsTestCase
{
    public function test_can_create_report(): void
    {
        Queue::fake();

        $response = $this->postJson('/api/reports/create', ['type' => 'access']);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.type', 'access')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.requested_by_id', (int) UsersModel::DEVELOPER)
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER)
            ->assertJsonPath('data.media_id', null);

        $this->assertDatabaseHas('reports', ['type' => 'access', 'status' => 'pending']);
        Queue::assertPushed(GenerateReportJob::class);
    }

    public function test_create_report_validation_fails_with_unknown_type(): void
    {
        $response = $this->postJson('/api/reports/create', ['type' => 'not_a_real_type']);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['type']);
    }

    public function test_create_report_validation_fails_when_user_activity_is_missing_a_target_user(): void
    {
        $response = $this->postJson('/api/reports/create', ['type' => 'user_activity']);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['params.user_id']);
    }

    public function test_cannot_create_report_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/reports/create', []);

        $response->assertStatus(403);
    }
}
