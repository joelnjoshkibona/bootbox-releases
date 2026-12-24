<?php

namespace App\Modules\Kernel\Access\Auth\Contracts;

use App\Modules\Kernel\Users\Users\UsersModel;

/** Nobody previews a role: the platform's own answer while no feature does. */
final class NoPreviewedAccess implements PreviewedAccess
{
    public function isRole(): bool
    {
        return false;
    }

    public function permissionNames(): array
    {
        return [];
    }

    public function roleLocationIds(UsersModel $user): ?array
    {
        return null;
    }

    public function current(): ?array
    {
        return null;
    }
}
