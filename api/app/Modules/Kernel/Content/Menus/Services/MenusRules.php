<?php

namespace App\Modules\Kernel\Content\Menus\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Platform\Support\ApplicationException;
use Illuminate\Validation\ValidationException;

/**
 * Menu Management rules shared by create, edit and reorder:
 *  - two levels only; a parent (display_mode set, or with children) stays top level;
 *  - a leaf needs exactly one permission, and it must exist; a parent has none;
 *  - display_mode is for parents, `animation` must suit the mode, `group_label` is for children;
 *  - the Forms page and Configuration can't be hidden, so nobody locks themselves out.
 */
class MenusRules
{
    public const MODES = ['dropdown', 'panel', 'section'];

    /** Animations each display mode offers ('default' = the mode's own default). */
    public const ANIMATIONS = [
        'dropdown' => ['default', 'stagger', 'fade', 'none'],
        'panel' => ['default', 'slide', 'fade', 'none'],
        'section' => ['default', 'none'],
    ];

    public static function isParent(?MenusModel $model, array $data = []): bool
    {
        if (array_key_exists('display_mode', $data) && $data['display_mode'] !== null) {
            return true;
        }

        return $model !== null && ($model->display_mode !== null || MenusModel::query()->where('parent_id', $model->id)->exists());
    }

    /** Rows that stay visible: Configuration (the parent that holds Menu Management). */
    public static function isLocked(MenusModel $model): bool
    {
        return $model->parent_id === null && $model->title === 'Configuration';
    }

    /**
     * @return array<string, mixed> the validated fields (only keys the caller sent are kept)
     */
    public static function validate(array $data, ?MenusModel $model, bool $creating = false): array
    {
        $valid = validator($data, [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'min:2', 'max:255'],
            'url' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:255'],
            'permission' => ['nullable'],
            'parent_id' => ['nullable', 'integer', 'exists:menus,id'],
            'position' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'module_route' => ['nullable', 'string', 'max:255'],
            'display_mode' => ['nullable', 'string', 'in:'.implode(',', self::MODES)],
            'animation' => ['nullable', 'string', 'in:default,stagger,fade,slide,none'],
            'group_label' => ['nullable', 'string', 'max:80'],
        ])->validate();

        if ($model && array_key_exists('parent_id', $valid) && $valid['parent_id'] !== null && $model->wouldCreateCycle((int) $valid['parent_id'])) {
            throw new ApplicationException(__('Cannot move this menu entry under itself or one of its own children.'), ['field' => 'parent_id', 'code' => 'CYCLE']);
        }

        $parent = self::isParent($model, $valid);
        $errors = [];

        $parentId = array_key_exists('parent_id', $valid) ? $valid['parent_id'] : $model?->parent_id;
        if ($parent && $parentId !== null) {
            $errors['parent_id'] = __('Parents stay at the top level.');
        }
        if (! $parent && $parentId !== null) {
            $holder = MenusModel::query()->find($parentId);
            if ($holder && ($holder->parent_id !== null || ! self::isParent($holder))) {
                $errors['parent_id'] = __('Pick a top-level parent menu.');
            }
        }

        if (array_key_exists('display_mode', $valid) && $valid['display_mode'] !== null && ! $parent) {
            $errors['display_mode'] = __('Only a parent opens as a dropdown, panel or section.');
        }
        if ($model && ! $model->display_mode && array_key_exists('display_mode', $valid) && $valid['display_mode'] !== null && $model->exists && ! $creating) {
            $errors['display_mode'] = __('A page cannot become a parent.');
        }

        $mode = array_key_exists('display_mode', $valid) ? $valid['display_mode'] : $model?->display_mode;
        if (isset($valid['animation'])) {
            if (! $mode) {
                $errors['animation'] = __('Only a parent has an animation.');
            } elseif (! in_array($valid['animation'], self::ANIMATIONS[$mode], true)) {
                $errors['animation'] = __('This animation does not suit the display mode.');
            }
        }

        if (isset($valid['group_label']) && $valid['group_label'] !== '' && $parent) {
            $errors['group_label'] = __('Group headings are for the children of a parent.');
        }

        if (array_key_exists('permission', $valid) || $creating) {
            $permission = $valid['permission'] ?? null;
            $names = array_values(array_filter((array) $permission));
            if ($parent) {
                if ($names !== []) {
                    $errors['permission'] = __('A parent has no permission of its own: it shows when any child shows.');
                }
            } elseif (count($names) !== 1) {
                $errors['permission'] = __('A page needs exactly one permission.');
            } elseif (! PermissionsModel::query()->where('name', $names[0])->exists()) {
                $errors['permission'] = __('That permission does not exist.');
            } else {
                $valid['permission'] = $names[0];
            }
        }

        if (array_key_exists('is_active', $valid) && $valid['is_active'] === false && $model && self::isLocked($model)) {
            $errors['is_active'] = __('This menu cannot be hidden, so nobody locks themselves out.');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(array_map(fn ($m) => [$m], $errors));
        }

        return $valid;
    }
}
