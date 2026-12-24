<?php

namespace App\Modules\Kernel\Organizations\Organizations\Services;

use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** POST /organizations/enter: remember the organization the user entered, and optionally to open it next sign-in. */
class OrganizationsEnterService
{
    public function execute(array $data)
    {
        DB::beginTransaction();
        try {
            $validData = $this->validateData($data);
            $result = $this->process($validData);
            DB::commit();

            return $result;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateData(array $data): array
    {
        return validator($data, [
            'slug' => 'required|string|max:100',
            'open_last' => 'nullable|boolean',
        ])->validate();
    }

    public function process(array $data): array
    {
        /** @var UsersModel $user */
        $user = Auth::user();
        $organization = Organizations::findBySlug($data['slug']);

        if (! $organization) {
            throw new \Exception(__('messages.organization_not_found'), 404);
        }

        if (! Organizations::isMember($user, $organization->id)) {
            throw new \Exception(__('messages.organization_forbidden'), 403);
        }

        $changes = ['last_organization_id' => $organization->id];
        if (array_key_exists('open_last', $data) && $data['open_last'] !== null) {
            $changes['open_last_organization'] = (bool) $data['open_last'];
        }
        $user->update($changes);

        // stamp the primary row in this organization (the developer may have none: skip).
        $row = Organizations::assignments($user, $organization->id)
            ->orderByDesc('is_primary')->orderBy('created_at')->first();
        $row?->forceFill(['last_entered_at' => now()])->saveQuietly();

        return (new OrganizationPresenter)->present($user, collect([$organization]))[0];
    }
}
