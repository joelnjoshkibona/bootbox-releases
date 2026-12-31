<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Platform\Actions\KeepsValues;
use App\Platform\Actions\ModuleOperations;
use App\Platform\Actions\PendingSave;
use App\Platform\Actions\RecordOperation;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Approval for something a module does to a record that is neither its action nor its delete (RecordOperation). */
final class ModuleOperationApproval extends ModuleActionApproval
{
    protected function entry(): array
    {
        return ModuleOperations::of($this->module)[$this->key];
    }

    public function operation(): RecordOperation
    {
        return ModuleOperations::make($this->module, $this->key);
    }

    public function subjectType(): string
    {
        return $this->operation()->subjectType();
    }

    public function find(string $id): Model
    {
        return $this->operation()->find($id);
    }

    public function authorize(Model $subject): void
    {
        $holds = array_filter($this->operation()->permissions(), fn (string $permission) => Gate::allows('permission', [$permission]));
        abort_if($holds === [], 403);
    }

    public function locationId(Model $subject): ?int
    {
        return $this->operation()->locationId($subject);
    }

    public function label(Model $subject): string
    {
        return $this->operation()->label($subject);
    }

    public function meta(Model $subject, array $input): array
    {
        if ($this->operation() instanceof KeepsValues) {
            throw new ApplicationException(__('Send the change itself: it asks for the approval.')); // with what it would set
        }
        if (($why = $this->operation()->refusal($subject)) !== null) {
            throw new ActionNotRun($why);
        }

        return ['label' => $this->label($subject)];
    }

    protected function apply(RequestsModel $request, Model $subject): ?string
    {
        $operation = $this->operation();
        if (($why = $operation->refusal($subject)) !== null) {
            return $why;
        }
        if (! $operation instanceof KeepsValues) {
            $operation->run($subject);

            return null;
        }
        $meta = (array) $request->subject_meta;
        if ($operation->now($subject) != $meta['base']) {
            return __('It was changed after this was asked. Nothing newer is overwritten: ask again.');
        }
        $user = $this->requester($request, $operation->permissions(), $this->locationId($subject));
        if (is_string($user)) {
            return $user;
        }
        self::as($user, fn () => $operation->run($subject, (array) $meta['input']));

        return null;
    }

    /** What a request keeps of an operation that sets something. */
    public function metaOf(PendingSave $save): array
    {
        $operation = $this->operation();

        return [
            'label' => $this->label($save->record),
            'input' => $save->input,
            'changes' => $save->changes,
            'base' => $operation instanceof KeepsValues ? $operation->now($save->record) : [],
        ];
    }
}
