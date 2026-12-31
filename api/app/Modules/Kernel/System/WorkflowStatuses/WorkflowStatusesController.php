<?php

namespace App\Modules\Kernel\System\WorkflowStatuses;

use App\Http\Controllers\Controller;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use App\Platform\Support\Languages;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The workflow statuses API: read a workflow's statuses (any user: pills, filters and tabs need them), relabel and reset (Settings). */
class WorkflowStatusesController extends Controller
{
    private const FIELDS = ['id', 'code', 'label', 'labels', 'tone', 'sort_order', 'is_terminal'];

    /** The workflows of the enabled modules, for Settings › Statuses: key and name (the manifest's, else the key in words), in key order. */
    public function workflows(): JsonResponse
    {
        $out = [];
        foreach (WorkflowRegistry::all() as $key => $def) {
            $out[] = ['key' => $key, 'name' => $def['name'] ?? Str::headline($key), 'names' => (object) ($def['names'] ?? []), 'module' => $def['module']];
        }
        usort($out, fn ($a, $b) => strcmp($a['key'], $b['key']));

        return response()->json(Helpers::success($out, 'Workflows fetched'));
    }

    public function list(Request $request): JsonResponse
    {
        return $this->guard(fn () => Helpers::success($this->rows((string) $request->query('workflow', '')), 'Workflow statuses fetched'));
    }

    /**
     * Only the label (English), the other languages' labels, the tone and the order change; codes and is_terminal never
     * do: code compares them. `labels` sets the languages it names and keeps the others (null or '' clears one);
     * `label_sw`, from a phone app installed before, sets the Swahili.
     */
    public function edit(Request $request, string $workflow, int $id): JsonResponse
    {
        return $this->guard(function () use ($request, $workflow, $id) {
            $extra = array_diff(array_keys($request->all()), ['label', 'labels', 'label_sw', 'tone', 'sort_order']);
            if ($extra !== []) {
                throw new ApplicationException(__('Only label, labels, tone and sort_order can change'), array_fill_keys(array_values($extra), [__('This cannot change')]));
            }
            $others = array_values(array_diff(Languages::codes(), ['en']));
            $valid = validator($request->all(), [
                'label' => ['sometimes', 'required', 'string', 'max:120'],
                'labels' => ['sometimes', 'array:'.implode(',', $others)],
                'labels.*' => ['nullable', 'string', 'max:120'],
                'label_sw' => ['sometimes', 'nullable', 'string', 'max:120'],
                'tone' => ['sometimes', 'required', Rule::in(WorkflowStatusesModel::TONES)],
                'sort_order' => ['sometimes', 'required', 'integer', 'min:0'],
            ])->validate();
            $row = WorkflowStatusesModel::of($workflow)->findOrFail($id);
            $set = (array) ($valid['labels'] ?? []) + (array_key_exists('label_sw', $valid) ? ['sw' => $valid['label_sw']] : []);
            unset($valid['labels'], $valid['label_sw']);
            if ($set !== [] || $request->has('labels')) {
                $labels = array_filter(array_merge((array) ($row->labels ?? []), $set), fn ($w) => is_string($w) && trim($w) !== '');
                $valid['labels'] = $labels ?: null;
            }
            $row->update($valid);
            app(WorkflowStatuses::class)->forget($workflow);

            return Helpers::success($this->rows($workflow), 'Status saved');
        });
    }

    public function reset(string $workflow): JsonResponse
    {
        return $this->guard(function () use ($workflow) {
            app(WorkflowStatuses::class)->reset($workflow);

            return Helpers::success($this->rows($workflow), 'Statuses reset to their defaults');
        });
    }

    private function rows(string $workflow): array
    {
        $locked = WorkflowRegistry::lockedCodes($workflow); // the module's, by code

        // label_sw: the Swahili, as phone apps installed before `labels` read it
        return app(WorkflowStatuses::class)->rows($workflow)->map(fn (WorkflowStatusesModel $r) => array_merge($r->only(self::FIELDS), ['labels' => (object) ($r->labels ?? [])]) + ['label_sw' => $r->labels['sw'] ?? null, 'locked' => in_array($r->code, $locked, true)])->values()->all();
    }

    private function guard(callable $run): JsonResponse
    {
        try {
            $result = $run();
        } catch (ApplicationException $e) {
            $result = Helpers::validationError((array) $e->getData(), $e->getMessage());
        } catch (ModelNotFoundException) {
            $result = Helpers::error('Status not found', 404);
        }

        return response()->json($result, $result['code'] ?? 200);
    }
}
