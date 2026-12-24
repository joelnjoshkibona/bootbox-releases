<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Platform\Actions\ModuleDeletes;
use Illuminate\Database\Eloquent\Model;

/**
 * Approval for deleting a module's record: nothing to declare, every module with a delete has it (ModuleDeletes). A delete
 * that is blocked cannot be asked for; once approved it is checked again, then the module's own delete service runs.
 */
final class ModuleDeleteApproval extends ModuleActionApproval
{
    public function __construct(string $module)
    {
        parent::__construct($module, ModuleDeletes::KEY);
    }

    protected function entry(): array
    {
        return ModuleDeletes::entry($this->module) + ['icon' => 'Trash2'];
    }

    public function meta(Model $subject, array $input): array
    {
        if (($why = ModuleDeletes::refusal($this->module, $subject)) !== null) {
            throw new ActionNotRun($why);
        }

        return ['label' => $this->label($subject)];
    }

    protected function apply(RequestsModel $request, Model $subject): ?string
    {
        return ModuleDeletes::refusal($this->module, $subject) ?? ModuleDeletes::run($this->module, $subject);
    }
}
