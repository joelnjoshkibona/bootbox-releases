<?php

namespace App\Platform\Actions;

use Illuminate\Database\Eloquent\Model;

/** Nothing waits for an approval: the platform's own answer while no feature approves. */
final class NoActionApprovals implements ActionApprovals
{
    public function needsApproval(string $module, string $key, Model $record): bool
    {
        return false;
    }

    public function save(PendingSave $save): array
    {
        throw new \LogicException('Nothing waits for an approval while no feature approves.');
    }

    public function batch(PendingBatch $batch): array
    {
        throw new \LogicException('Nothing waits for an approval while no feature approves.');
    }

    public function waiting(): array
    {
        return [];
    }
}
