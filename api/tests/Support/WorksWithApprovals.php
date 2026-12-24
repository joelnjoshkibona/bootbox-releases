<?php

namespace Tests\Support;

use App\Modules\Core\Approvals\Requests\Engine\ApprovalActions;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesCatalog;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Helpers;
use Illuminate\Testing\TestResponse;
use Tests\Support\ApprovalDoubles\ProductActionDouble;
use Tests\Support\ApprovalDoubles\SampleActionDouble;

/**
 * An organization for approval tests: Kilima Retail with its Arusha Branch, Amina (Owner, at the root), Omari (Admin, at
 * the root) and Rehema (Viewer + the custom role Field officer at the branch), the seven sample actions (ApprovalDoubles) and
 * the organization's workflows for them.
 */
trait WorksWithApprovals
{
    use WorksInOrganizations;

    protected LocationsModel $org;

    protected LocationsModel $branch;

    protected UsersModel $amina;

    protected UsersModel $omari;

    protected UsersModel $rehema;

    protected RolesModel $fieldOfficer;

    /** @var array<int, string> */
    protected array $tokens = [];

    protected function setUpApprovals(): void
    {
        $this->org = $this->makeOrganization('Kilima Retail');
        $this->branch = $this->makeBranch($this->org, 'Arusha Branch');
        SampleActionDouble::$ran = [];
        foreach (SampleActionDouble::all() as $code => $class) {
            ApprovalActions::register($code, $class);
        }
        // A product's own gated action after the samples, as a product module declares one: no approval test may
        // assume the seven samples are the only actions.
        ApprovalActions::register(ProductActionDouble::CODE, ProductActionDouble::class);
        [$this->fieldOfficer] = CurrentOrganization::instance()->run($this->org, fn () => [$this->makeFieldOfficerRole(), RequestTypesCatalog::ensure()]);
        $this->amina = $this->makeUserIn($this->org, 'owner', [], null, ['name' => 'Amina Juma', 'phone' => '+255700046102']);
        $this->omari = $this->makeUserIn($this->org, 'admin', [], null, ['name' => 'Omari Mwinyi', 'phone' => '+255700011707']);
        $this->rehema = $this->makeUserIn($this->org, 'viewer', [$this->fieldOfficer], $this->branch, ['name' => 'Rehema Mrema', 'phone' => null]);
        CurrentOrganization::instance()->set($this->org);
    }

    /** A custom role "Field officer" holding the sample actions' permissions (a product's own custom roles look the same). */
    protected function makeFieldOfficerRole(): RolesModel
    {
        foreach (array_keys(SampleActionDouble::SAMPLES) as $name) {
            Helpers::savePermission(['name' => $name, 'title' => $name, 'module' => strstr($name, '.', true)]);
        }

        return RolesModel::query()->create([
            'name' => 'Field officer', 'description' => 'Does the work and asks for approval.', 'role_type' => 'custom',
            'permissions' => ['Requests.create', 'Requests.list', ...array_keys(SampleActionDouble::SAMPLES)],
            'status_id' => StatusesModel::ACTIVE,
            'created_by_id' => UsersModel::SYSTEM,
        ])->fresh();
    }

    protected function tearDownApprovals(): void
    {
        foreach (array_keys(SampleActionDouble::all()) as $code) {
            ApprovalActions::register($code, null);
        }
        ApprovalActions::register(ProductActionDouble::CODE, null);
    }

    /** Headers for $user inside the approvals' organization (one token per user per test). */
    protected function as(UsersModel $user): array
    {
        $this->branchTokens[$user->id] ??= $user->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards(); // the next request signs in afresh as $user

        return $this->asUserIn($user, $this->org, $this->branchTokens[$user->id]);
    }

    /** Rehema, the field officer, asks for $code through the gate. */
    protected function raise(string $code, string $note = 'Please', ?UsersModel $by = null): TestResponse
    {
        return $this->postJson('/api/approvals/gate/requests', [
            'action' => $code, 'subject_type' => SampleActionDouble::SAMPLES[$code][3], 'subject_id' => $this->branch->uuid, 'note' => $note,
        ], $this->as($by ?? $this->rehema));
    }

    protected function raised(string $code, string $note = 'Please', ?UsersModel $by = null): RequestsModel
    {
        $uuid = $this->raise($code, $note, $by)->assertCreated()->json('data.uuid');

        return RequestsModel::withoutGlobalScopes()->where('uuid', $uuid)->firstOrFail();
    }

    protected function type(string $code): RequestTypesModel
    {
        return RequestTypesModel::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('code', $code)->firstOrFail();
    }
}
