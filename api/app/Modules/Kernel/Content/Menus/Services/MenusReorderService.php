<?php

namespace App\Modules\Kernel\Content\Menus\Services;

use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Persists a drag-and-drop reorder from the admin management UI: an array
 * of {id, parent_id, position} tuples describing the new arrangement
 * (typically every sibling touched by the drag, not necessarily the whole
 * tree). Applied in one transaction so a partial failure never leaves the
 * tree half-reordered.
 */
class MenusReorderService
{
    public function execute(array $data)
    {
        DB::beginTransaction();
        try {
            $validData = $this->validateData($data);
            $this->guardAgainstCycles($validData['entries']);
            $this->guardTwoLevels($validData['entries']);
            $result = $this->process($validData);
            DB::commit();

            return $result;
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateData(array $data): array
    {
        return validator(
            $data,
            [
                'entries' => ['required', 'array', 'min:1'],
                'entries.*.id' => ['required', 'integer', 'exists:menus,id'],
                'entries.*.parent_id' => ['nullable', 'integer', 'exists:menus,id'],
                'entries.*.position' => ['required', 'integer', 'min:0'],
                'entries.*.group_label' => ['nullable', 'string', 'max:80'],
            ]
        )->validate();
    }

    /** @param array<int, array{id:int, parent_id: ?int, position:int}> $entries */
    protected function guardAgainstCycles(array $entries): void
    {
        foreach ($entries as $entry) {
            if ($entry['parent_id'] === null) {
                continue;
            }
            if ((int) $entry['parent_id'] === (int) $entry['id']) {
                throw new ApplicationException(
                    __('A menu entry cannot be its own parent.'),
                    ['field' => 'parent_id', 'code' => 'CYCLE']
                );
            }

            $model = MenusModel::find($entry['id']);
            if ($model && $model->wouldCreateCycle((int) $entry['parent_id'])) {
                throw new ApplicationException(
                    __('Cannot move this menu entry under itself or one of its own children.'),
                    ['field' => 'parent_id', 'code' => 'CYCLE']
                );
            }
        }
    }

    /**
     * two levels only, and a parent stays top level. Judged on the tree as it will be after the
     * move: every row that has a parent must have a parent that is itself top level.
     *
     * @param  array<int, array{id:int, parent_id: ?int}>  $entries
     */
    protected function guardTwoLevels(array $entries): void
    {
        $parents = MenusModel::query()->pluck('parent_id', 'id')->all();
        $given = [];
        foreach ($entries as $entry) {
            $parents[$entry['id']] = $entry['parent_id'];
            $given[$entry['id']] = true;
        }
        $modes = MenusModel::query()->whereIn('id', array_keys($given))->pluck('display_mode', 'id');

        foreach ($given as $id => $_) {
            $parentId = $parents[$id] ?? null;
            if ($parentId === null) {
                continue;
            }
            if (($parents[$parentId] ?? null) !== null || $modes->get($id) !== null || in_array($id, $parents, true)) {
                throw new ApplicationException(__('Menus have two levels, and a parent stays at the top level.'), ['field' => 'parent_id', 'code' => 'DEPTH']);
            }
        }
    }

    public function process(array $validData): array
    {
        $updatedById = Auth::id();

        foreach ($validData['entries'] as $entry) {
            $changes = [
                'parent_id' => $entry['parent_id'],
                'position' => $entry['position'],
                'updated_by_id' => $updatedById,
            ];
            if (array_key_exists('group_label', $entry)) {
                $changes['group_label'] = $entry['parent_id'] === null ? null : ($entry['group_label'] ?: null);
            }
            MenusModel::query()->where('id', $entry['id'])->update($changes);
        }

        return Helpers::success(['updated' => count($validData['entries'])], 'Menu order updated successfully');
    }
}
