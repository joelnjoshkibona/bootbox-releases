<?php

namespace App\Platform\Actions;

use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Model;

/**
 * an action's service, `Services/{Module}{Action}Service.php`. The developer writes `handle()` (and `rules()` when
 * the action has fields); the platform finds the record within the user's reach, validates, runs it in a transaction
 * and gates it by approval as the module's manifest says. A generator writes this file once and never again.
 */
abstract class ModuleAction
{
    /** The rules for the action's fields (its dialog); none for an action that only confirms. */
    public function rules(): array
    {
        return [];
    }

    /** Does the action to the record. Throw ApplicationException (or a ValidationException) when it cannot apply. */
    abstract public function handle(Model $record, array $data): void;

    /** @return array the fields, validated */
    public function validate(array $input): array
    {
        return $this->rules() === [] ? [] : validator($input, $this->rules())->validate();
    }

    /**
     * One row of a bulk run (ListServiceTrait): no fields, and a row whose action must wait for approval is
     * skipped with the reason instead of running.
     */
    public function execute(array $context, array $params): array
    {
        [$module, $key] = ModuleActions::keyOf(static::class);
        $record = ModuleActions::find($module, (string) $params['uuid']);
        if (($why = ModuleActions::refusal($module, $key, $record)) !== null) {
            throw new ApplicationException($why); // the bulk run skips this row with the reason
        }
        if (ActionGate::holds($module, $key, $record)) {
            throw new ApprovalNeeded;
        }
        ModuleActions::stamp($record);
        $data = $this->validate([]);
        ActionGate::within(fn () => ActionJournal::record($module, $key, $record, fn () => $this->handle($record, $data))); // journaled, so a declared reverse can undo it

        return Helpers::success($record->fresh());
    }
}
