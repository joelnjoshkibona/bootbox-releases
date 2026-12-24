<?php

namespace App\Modules\Core\Work\Reports\Tests;

use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated Reports test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class ReportsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createReportFixture(array $overrides = []): ReportsModel
    {
        return ReportsModel::create(array_merge([
            'type' => 'Test Type '.uniqid(),
            'params' => ['test'],
            'status' => 'Test St'.uniqid(),
            'media_id' => null,
            'error_message' => 'Test ErrorMessage '.uniqid(),
            // The acting user's own report: another user's is "not found" (ReportsController::ownReports).
            'requested_by_id' => UsersModel::DEVELOPER,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
