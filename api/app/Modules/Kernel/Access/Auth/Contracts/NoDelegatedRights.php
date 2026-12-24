<?php

namespace App\Modules\Kernel\Access\Auth\Contracts;

use App\Modules\Kernel\Users\Users\UsersModel;

/** Nobody acts on anyone's behalf: the platform's own answer while no feature grants delegated rights. */
final class NoDelegatedRights implements DelegatedRights
{
    public function for(UsersModel $user, ?int $organizationId = null): array
    {
        return [];
    }

    public function own(callable $fn): mixed
    {
        return $fn();
    }

    public function passes(string $name): bool
    {
        return false;
    }

    public function summary(UsersModel $user, ?int $organizationId = null): array
    {
        return [];
    }

    public function markUsed(int $delegatorId): void {}

    public function usedFor(): ?int
    {
        return null;
    }
}
