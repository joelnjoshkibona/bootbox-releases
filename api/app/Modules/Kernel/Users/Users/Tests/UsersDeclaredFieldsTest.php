<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Forms\RecordFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Support\OffersThePlatformsRoles;
use Tests\Support\ProductRoleDoubles\ProductModules;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * A product adds a field to users without touching Users: its module declares "record_fields": {"Users": Class}, and
 * inviting, editing and viewing a user validate, save and send it, as they do for a location's declared fields.
 */
class UsersDeclaredFieldsTest extends TestCase
{
    use OffersThePlatformsRoles;
    use WorksInOrganizations;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::table('users', fn (Blueprint $t) => $t->string('employee_number', 20)->nullable());
        ProductModules::add('Badges', ['record_fields' => ['Users' => EmployeeNumberFields::class]]);
    }

    protected function tearDown(): void
    {
        ProductModules::reset();
        parent::tearDown();
    }

    public function test_a_declared_field_is_validated_saved_and_sent_with_a_user(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeUserIn($org, 'owner');
        $as = $this->asUserIn($owner, $org);
        $branch = $org->id;

        $this->postJson('/api/users/invite', ['contact' => 'omari@example.com', 'main_role' => 'viewer', 'locations' => [(string) $branch], 'employee_number' => 'way too long for the field'], $as)->assertStatus(422)->assertJsonValidationErrors('employee_number');
        $this->postJson('/api/users/invite', ['contact' => 'omari@example.com', 'main_role' => 'viewer', 'locations' => [(string) $branch], 'employee_number' => 'E-104'], $as)->assertSuccessful();

        $omari = UsersModel::where('email', 'omari@example.com')->firstOrFail();
        $this->assertSame('E-104', $omari->employee_number);
        $view = $this->getJson("/api/users/{$omari->uuid}/view", $as)->assertOk()->json('data');
        $this->assertSame('E-104', $view['employee_number_label']);

        $this->putJson("/api/users/{$omari->uuid}/edit", ['name' => 'Omari', 'username' => $omari->username, 'status_id' => $omari->status_id, 'employee_number' => 'E-200'], $as)->assertOk();
        $this->assertSame('E-200', $omari->fresh()->employee_number);
    }
}

class EmployeeNumberFields implements RecordFields
{
    public function rules(): array
    {
        return ['employee_number' => ['nullable', 'string', 'max:20']];
    }

    public function resolve(array $valid, ?Model $current): array
    {
        return $valid;
    }

    public function view(Model $model): array
    {
        return ['employee_number_label' => $model->employee_number];
    }
}
