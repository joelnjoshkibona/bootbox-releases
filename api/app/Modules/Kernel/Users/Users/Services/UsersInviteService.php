<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Auth\Services\Auth\LoginIdentifier;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\Contracts\Invitations;
use App\Modules\Kernel\Users\Users\Operations\ChangeMainRole;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Forms\DeclaredFields;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * POST /users/invite: invite a user by email or phone with a main role and one or more locations
 * (the first is the primary). Users are global: someone who already exists is added to this
 * organization instead of being created twice. Phone invites use the SMS sender when one is configured,
 * otherwise the admin gets the invitation link to copy.
 */
class UsersInviteService
{
    public function execute(array $data): array
    {
        $valid = validator($data, [
            'contact' => ['required', 'string', 'max:255'],
            'main_role' => ['required', 'string', 'in:'.implode(',', array_keys(MainRoles::roles()))],
            'locations' => ['required', 'array', 'min:1'],
            'locations.*' => ['required', 'distinct'],
            ...DeclaredFields::rules('Users'), // fields other modules add to a user (module.json record_fields)
        ])->validate();
        $declared = DeclaredFields::resolve('Users', array_diff_key($valid, array_flip(['contact', 'main_role', 'locations'])));

        $contact = trim($valid['contact']);
        $isEmail = str_contains($contact, '@');
        if ($isEmail) {
            if (! filter_var($contact, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['contact' => [__('Enter a valid email address or phone number.')]]);
            }
            $contact = mb_strtolower($contact);
        } else {
            $contact = LoginIdentifier::normalizePhone($contact)
                ?? throw ValidationException::withMessages(['contact' => [__('Enter a valid email address or phone number.')]]);
        }

        $actor = UsersInOrganization::actor();
        if ($valid['main_role'] === 'owner' && ! ($actor && UsersInOrganization::isOwner($actor->id))) {
            return Helpers::error('Only an owner can invite another owner.', 403);
        }

        if ($why = ChangeMainRole::refusalForNew(MainRoles::idFor($valid['main_role']))) {
            throw ValidationException::withMessages(['main_role' => [$why]]);
        }

        // Locations: this organization's (OrganizationScope) and within the inviter's reach.
        $reachable = $actor ? app(LocationContextService::class)->getUserAccessibleLocations($actor, true) : [];
        // Each entry is a location uuid, or its numeric id as the API select sends it.
        $refs = array_map('strval', $valid['locations']);
        $ids = array_values(array_filter($refs, 'ctype_digit'));
        $found = LocationsModel::query()->where(fn ($q) => $q->whereIn('uuid', $refs)->orWhereIn('id', $ids))->get();
        $ordered = [];
        foreach ($refs as $ref) {
            $location = $found->first(fn ($l) => $l->uuid === $ref || (string) $l->id === $ref);
            if (! $location || ! in_array($location->id, $reachable, true)) {
                throw ValidationException::withMessages(['locations' => [__('One of the selected locations does not exist.')]]);
            }
            $ordered[] = $location;
        }

        // a deleted user keeps their address, so an invitation to it brings them back
        $existing = UsersModel::withTrashed()->where($isEmail ? 'email' : 'phone', $contact)->first();
        // The system and developer accounts are the platform's, never a user of an organization: an address they hold (DEVELOPER_EMAIL
        // can be a real user's) is refused rather than handing that account to the organization.
        if ($existing && in_array((string) $existing->id, [UsersModel::SYSTEM, UsersModel::DEVELOPER], true)) {
            throw ValidationException::withMessages(['contact' => [__('This address belongs to a platform account. Invite them with another address, or give the platform account a different one (DEVELOPER_EMAIL).')]]);
        }
        if ($existing && UsersInOrganization::rows($existing->id)->exists()) {
            throw ValidationException::withMessages(['contact' => [__('This user is already in this organization.')]]);
        }

        $roleId = MainRoles::idFor($valid['main_role']);
        // with Invitations switched off nothing is sent: the user is active at once and sets a password with Forgot password
        $invites = app(Invitations::class)->sends();
        $user = DB::transaction(function () use ($existing, $isEmail, $contact, $ordered, $roleId, $invites, $declared) {
            $user = $existing ?? UsersModel::create([
                'name' => $isEmail ? Str::before($contact, '@') : $contact,
                'username' => $this->freeUsername($isEmail ? Str::before($contact, '@') : 'user'.preg_replace('/\D/', '', $contact)),
                $isEmail ? 'email' : 'phone' => $contact,
                'password' => Hash::make(Str::random(32)),
                'status_id' => $invites ? StatusesModel::PENDING : StatusesModel::ACTIVE,
                'created_by_id' => auth()->id(),
            ]);
            if ($user->trashed()) {
                $user->forceFill(['password' => Hash::make(Str::random(32)), 'status_id' => $invites ? StatusesModel::PENDING : StatusesModel::ACTIVE])->restore();
            }
            if ($declared !== []) {
                $user->update($declared);
            }
            if (! $invites && (string) $user->status_id === StatusesModel::PENDING) {
                $user->update(['status_id' => StatusesModel::ACTIVE]); // invited before the switch went off
            }
            foreach ($ordered as $i => $location) {
                UserLocationsModel::create([
                    'user_id' => $user->id,
                    'location_id' => $location->id,
                    'role_id' => $roleId,
                    'is_primary' => $i === 0,
                    'roles' => [],
                    'created_by_id' => auth()->id() ?? UsersModel::SYSTEM,
                ]);
            }

            return $user;
        });
        app(EffectivePermissionService::class)->bump();

        // Someone who already signs in only needs to be told; a pending user gets (another) invitation.
        $link = null;
        if (! $invites) {
            return Helpers::success(['user' => app(UsersListService::class)->rowFor($user->id), 'delivery' => 'none'], 'User added', 201);
        }
        if ($user->status_id == StatusesModel::PENDING || ! $existing) {
            $result = app(Invitations::class)->send($user->id);
            $link = $result['data']['invitation_url'] ?? null;
        }
        $delivery = $isEmail ? 'email' : (config('services.sms.driver') === 'njiwa' ? 'sms' : 'link');

        return Helpers::success(array_filter([
            'user' => app(UsersListService::class)->rowFor($user->id),
            'delivery' => $delivery,
            'invite_link' => $delivery === 'link' ? $link : null,
        ], fn ($v) => $v !== null), 'Invitation sent', 201);
    }

    private function freeUsername(string $base): string
    {
        $base = Str::slug($base, '.') ?: 'user';
        $name = $base;
        for ($n = 2; UsersModel::withTrashed()->where('username', $name)->exists(); $n++) {
            $name = $base.$n;
        }

        return $name;
    }
}
