<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\Requests\Engine\RequestPresenter;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\TestCase;

/** A request's subject opens its record's page by the record's uuid, never its row id. */
class RequestSubjectPathTest extends TestCase
{
    protected function tearDown(): void
    {
        unset(RequestPresenter::$subjectRoutes[UsersModel::class]);
        parent::tearDown();
    }

    public function test_the_path_uses_the_subjects_uuid_when_the_snapshot_has_no_id(): void
    {
        $user = UsersModel::query()->withoutGlobalScopes()->firstOrFail();
        $request = new RequestsModel(['subject_type' => UsersModel::class, 'subject_id' => $user->id, 'subject_meta' => ['label' => 'Someone']]);

        $this->assertNull(RequestPresenter::subject($request)['path'], 'no page registered: no link');
        RequestPresenter::$subjectRoutes[UsersModel::class] = 'users';
        $this->assertSame('users/'.$user->uuid, RequestPresenter::subject($request)['path']);

        $request->subject_meta = ['label' => 'Someone', 'id' => 'frozen-id'];
        $this->assertSame('users/frozen-id', RequestPresenter::subject($request)['path'], 'an id the action froze wins');
    }
}
