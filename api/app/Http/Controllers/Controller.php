<?php

namespace App\Http\Controllers;

use App\Platform\Actions\ActionGate;
use App\Platform\Actions\ModuleActions;
use App\Platform\Actions\ModuleDeletes;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;

abstract class Controller
{
    /**
     * Every controller action goes through here (ControllerDispatcher), after the route's own
     * middleware — auth:sanctum and permission have already passed.
     *
     * A record delete — `delete{X}` — first runs its sibling `deleteCheck{X}` (the same check the
     * Delete dialog shows) and is refused with 422 when that check says `can_delete: false`. The
     * generated delete services delete without consulting their check, so before this only the UI
     * enforced it and a direct API call could delete a record still in use (an invoice with payments
     * allocated, an issued invoice, a received consignment). Doing it here covers every module,
     * including ones regenerated later, without editing generated code.
     *
     * A check that can't find the record (404) doesn't block: the delete answers "not found" itself.
     * A check that fails for any other reason blocks — deleting on an unknown answer is the unsafe
     * choice.
     */
    public function callAction($method, $parameters)
    {
        $refusal = $this->refuseDeleteFailingItsCheck($method);
        if ($refusal !== null) {
            return $refusal;
        }

        $response = $this->{$method}(...array_values($parameters));

        return str_starts_with($method, 'deleteCheck') ? $this->sayWhetherItWaits($response) : $response;
    }

    /**
     * A delete check also answers `data.approval`: true while deleting this record would wait for an approval, so the
     * Delete dialog asks for one instead. The module is the one of the route's own {Module}.delete permission.
     */
    private function sayWhetherItWaits(mixed $response): mixed
    {
        $result = $response instanceof JsonResponse ? $response->getData() : null;
        $uuid = $result->data->record->uuid ?? null;
        if (($result->status ?? false) !== true || ! is_string($uuid)) {
            return $response;
        }
        foreach (request()->route()?->middleware() ?? [] as $middleware) {
            $module = is_string($middleware) && preg_match('/^permission:(\w+)\.delete$/', $middleware, $m) ? $m[1] : null;
            if ($module !== null && in_array($module, ModuleDeletes::modules(), true)) {
                $record = ModuleActions::model($module)::query()->where('uuid', $uuid)->first();
                $result->data->approval = $record !== null && ActionGate::holds($module, ModuleDeletes::KEY, $record);
                $result->data->module = $module;
                $response->setData($result);
            }
        }

        return $response;
    }

    private function refuseDeleteFailingItsCheck(string $method): ?JsonResponse
    {
        if (! str_starts_with($method, 'delete') || str_starts_with($method, 'deleteCheck')) {
            return null;
        }
        $check = 'deleteCheck'.substr($method, strlen('delete'));
        if (! method_exists($this, $check)) {
            return null;
        }

        $response = app()->call([$this, $check], request()->route()?->parameters() ?? []);
        $result = $response instanceof JsonResponse ? $response->getData(true) : (array) $response;

        if (($result['code'] ?? null) === 404) {
            return null;
        }
        if (($result['status'] ?? false) !== true) {
            return response()->json(Helpers::error($result['message'] ?? 'The delete check failed.', 422, $result['data'] ?? null), 422);
        }
        if (($result['data']['can_delete'] ?? true) !== false) {
            return null;
        }

        $reasons = array_values(array_filter(array_column($result['data']['relationships'] ?? [], 'message')));
        $message = $reasons === []
            ? __('This record cannot be deleted.')
            : __('This record cannot be deleted: :reasons', ['reasons' => implode(' ', $reasons)]);

        return response()->json(Helpers::error($message, 422, $result['data']), 422);
    }
}
