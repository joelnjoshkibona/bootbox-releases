<?php

namespace App\Modules\Core\Approvals\RequestTypes\Tests;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;

class RequestTypesDeleteCheckServiceTest extends RequestTypesTestCase
{
    public function test_delete_check_reports_blocking_relationship_when_a_dependent_record_exists(): void
    {
        $fixture = $this->createRequestTypeFixture();
        ApprovalDelegationsModel::factory()->create()->requestTypes()->attach($fixture->id);

        $response = $this->getJson("/api/request-types/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);
    }
}
