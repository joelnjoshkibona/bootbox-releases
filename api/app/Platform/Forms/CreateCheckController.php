<?php

namespace App\Platform\Forms;

use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /{module}/create/check?lock[field]=…&hide[field]=…: before a form opens with settings, says what each fixed field
 * is (its id and its name, for the locked field the form shows) or refuses (403) a field the form may not fix or a
 * record the user can't see; the web then opens the plain form and says why. A module that needs more binds its own
 * {Module}CreateCheckService (execute(context) → the same answer), which is used instead.
 */
final class CreateCheckController
{
    public function __invoke(Request $request, string $module): JsonResponse
    {
        $context = ['lock' => (array) $request->query('lock', []), 'hide' => (array) $request->query('hide', [])];
        $own = (ModuleRegistry::enabled()[$module]['namespace'] ?? '')."\\Services\\{$module}CreateCheckService";
        $result = class_exists($own) ? app($own)->execute($context) : self::answer(FormContext::for($module)->resolve($context));

        return response()->json($result, $result['code']);
    }

    /** @param  array{fixed: array<string, array<string, mixed>>, refused: array{field: string, message: string}|null}  $resolved */
    public static function answer(array $resolved): array
    {
        if ($resolved['refused'] !== null) {
            return Helpers::error($resolved['refused']['message'], 403, ['field' => $resolved['refused']['field']]);
        }
        $out = ['locked' => [], 'hidden' => []];
        foreach ($resolved['fixed'] as $field => $f) {
            $out[$f['how'] === 'lock' ? 'locked' : 'hidden'][$field] = ['value' => $f['value'], 'uuid' => $f['uuid'], 'label' => $f['label']];
        }

        return Helpers::success($out, 'Form settings checked');
    }
}
