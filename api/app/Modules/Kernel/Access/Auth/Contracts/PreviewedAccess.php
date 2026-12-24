<?php

namespace App\Modules\Kernel\Access\Auth\Contracts;

use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * An admin previewing a role for this request: the request keeps the admin as its user, and the permissions, the
 * locations and the profile answer as the previewed role. Without a feature that previews (View as), nobody does:
 * NoPreviewedAccess. (Viewing as a user swaps the request's user outright, so it needs nothing here.)
 */
interface PreviewedAccess
{
    /** A role is being previewed in this request. */
    public function isRole(): bool;

    /** @return string[] the previewed role's permission names */
    public function permissionNames(): array;

    /** @return int[]|null the locations the previewed role reaches, for the admin previewing it; null when not previewing */
    public function roleLocationIds(UsersModel $user): ?array;

    /** What the profile says of the open preview (`view_as`), or null. */
    public function current(): ?array;
}
