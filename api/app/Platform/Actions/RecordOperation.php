<?php

namespace App\Platform\Actions;

use Illuminate\Database\Eloquent\Model;

/**
 * Something done to a record that is neither one of its module's `actions` nor its delete, and can wait for approval all
 * the same (removing a user from a location). Its module names it in module.json, `"operations": { "key": { "label",
 * "icon", "effect", "class", "approval"? } }`; its code is {Module}.{key}. The service that does it asks
 * ActionGate::holds() first, whichever route it is reached by, so there must be one such service.
 */
interface RecordOperation
{
    /** @return list<string> the permissions of the routes that do it: whoever holds one may ask for it */
    public function permissions(): array;

    /** The key of the module whose record it is about, sent as the request's subject_type. */
    public function subjectType(): string;

    /** The record, within the signed-in user's reach (404 otherwise). */
    public function find(string $uuid): Model;

    /** What the request is called: who, and from where. */
    public function label(Model $record): string;

    public function locationId(Model $record): ?int;

    /** Why it cannot be done now, or null. Asked before the request is sent, and again when it is approved. */
    public function refusal(Model $record): ?string;

    /** @param  array<string, mixed>  $values  what the request kept, for an operation that sets something (KeepsValues) */
    public function run(Model $record, array $values = []): void;
}
