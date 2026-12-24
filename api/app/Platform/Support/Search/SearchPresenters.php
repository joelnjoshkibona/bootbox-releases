<?php

namespace App\Platform\Support\Search;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The second line of a search result, per module (`sub` in the module.json "search" entry): receives the
 * page's rows and returns one line per row, in order.
 */
class SearchPresenters
{
    /** role · email (or phone). */
    public static function users(Collection $rows): array
    {
        $organizationId = CurrentOrganization::instance()->id();
        $roleNames = RolesModel::withoutGlobalScopes()->pluck('name', 'id');

        return $rows->map(function ($user) use ($organizationId, $roleNames) {
            $roleId = $organizationId ? Organizations::mainRoleId($user, $organizationId) : null;

            return collect([$roleNames[$roleId] ?? null, $user->email ?: $user->phone])->filter()->implode(' · ');
        })->all();
    }

    /** type · code. */
    public static function locations(Collection $rows): array
    {
        $rows->load('locationType');

        return $rows->map(fn ($location) => collect([
            $location->locationType ? Str::title(mb_strtolower((string) $location->locationType->name)) : null,
            $location->code,
        ])->filter()->implode(' · '))->all();
    }

    /** Main role | Custom role · N permissions. */
    public static function roles(Collection $rows): array
    {
        return $rows->map(function ($role) {
            $count = count($role->permissions ?? []);

            return ($role->role_type === 'system' ? __('Main role') : __('Custom role')).' · '.trans_choice('{1} :count permission|[0,*] :count permissions', $count, ['count' => $count]);
        })->all();
    }

    /** RQ-2026-0014 · Branch Opening Checklist: Arusha (the subject's label lives in subject_meta; older rows led their reason with it). */
    public static function requestTitle($request): string
    {
        $meta = $request->subject_meta ?? null;
        $meta = is_string($meta) ? (json_decode($meta, true) ?: []) : (array) $meta;
        $subject = trim((string) ($meta['label'] ?? Str::before((string) $request->reason, "\n")));

        return $subject === '' ? (string) $request->number : $request->number.' · '.$subject;
    }
}
