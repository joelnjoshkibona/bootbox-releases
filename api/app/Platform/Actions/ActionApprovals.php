<?php

namespace App\Platform\Actions;

use Illuminate\Database\Eloquent\Model;

/**
 * Whether an action on a record (a module's own, or `delete`) must wait for an approval first. Without a feature that
 * approves (Approvals), an action runs at once: NoActionApprovals. Ask through ActionGate, never directly.
 */
interface ActionApprovals
{
    public function needsApproval(string $module, string $key, Model $record): bool;

    /**
     * A create, an edit or an operation that sets something (KeepsValues) that waits (needsApproval() said so): 409 with what it would do and who decides, or, when the
     * caller asks for it (`_approval` in the request's body, with a note), the request it became, 202.
     *
     * @return array the response envelope
     */
    public function save(PendingSave $save): array;

    /**
     * Many records whose action waits, as one request: answers as save() does, 409 with what it covers and who decides,
     * or 202 with the request once the caller asks for it.
     *
     * @return array the response envelope
     */
    public function batch(PendingBatch $batch): array;

    /**
     * The actions that wait now for the signed-in user in the current organization, by permission name, for the words on
     * buttons ("Request to delete"); a record may still be let through.
     *
     * @return list<string>
     */
    public function waiting(): array;
}
