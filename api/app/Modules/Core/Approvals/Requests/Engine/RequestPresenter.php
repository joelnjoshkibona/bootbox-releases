<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\RequestApprovals\RequestApprovalsModel;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Platform\Actions\SaveChanges;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A request as the web reads it: RequestView for the request page and every action on it, and
 * the shorter row of the inbox list. Who can approve is worked out live (ApprovalRouting), for the signed-in user.
 */
class RequestPresenter
{
    public static function view(RequestsModel $request, int $viewerId, ?ApprovalRoster $roster = null): array
    {
        $roster ??= ApprovalEngine::roster($request);
        $type = RequestTypesModel::withoutGlobalScopes()->find($request->request_type_id);
        $steps = ApprovalEngine::steps((int) $request->request_type_id);
        $rows = RequestApprovalsModel::query()->where('request_id', $request->id)
            ->where('decision', '!=', RequestApprovalsModel::DECISION_PENDING)->orderBy('acted_at')->orderBy('id')->get();
        $locationName = $roster->locationName($request->location_id ? (int) $request->location_id : null)
            ?? ($request->location_id ? DB::table('locations')->where('id', $request->location_id)->value('name') : null);

        $currentRoute = null;
        $presented = $steps->map(function (RequestTypeStepsModel $step) use ($request, $rows, $roster, $locationName, &$currentRoute) {
            $chips = ApprovalRouting::approversOf($step, $roster);
            $route = ApprovalEngine::route($request, $step, $roster);
            if ((int) $step->step_no === (int) $request->current_step) {
                $currentRoute = $route;
            }
            $mine = $rows->where('step_no', $step->step_no);

            return [
                'name' => self::stepName($step),
                'rule' => ApprovalRouting::rule($chips, (string) ($step->approver_combinator ?: 'or'), max(1, (int) $step->required_approvals), $locationName),
                'state' => self::stepState($request, (int) $step->step_no),
                'required' => max(1, (int) $step->required_approvals),
                'need' => $route['need'],
                'got' => $mine->where('decision', RequestApprovalsModel::DECISION_APPROVED)->pluck('approver_user_id')->unique()->count(),
                'escalated' => $route['escalated'],
                'short' => $route['short'],
                'users' => array_map(fn ($p) => ['uuid' => $p['uuid'], 'name' => $p['name'], 'why' => $p['why']], $route['users']),
                'decisions' => $mine->map(fn (RequestApprovalsModel $r) => [
                    'by' => $roster->user((int) $r->approver_user_id),
                    'acted_by' => $r->acted_by_user_id && (int) $r->acted_by_user_id !== (int) $r->approver_user_id ? $roster->user((int) $r->acted_by_user_id) : null,
                    'decision' => $r->decision,
                    'comment' => $r->comment === ApprovalEngine::OWNER_COMPLETED ? __(ApprovalEngine::OWNER_COMPLETED) : $r->comment,
                    'at' => $r->acted_at?->toIso8601String(),
                    'override' => (bool) $r->is_owner_override,
                ])->values()->all(),
            ];
        })->values()->all();

        $acting = ApprovalEngine::actingFor($request, $viewerId, $roster, $currentRoute);
        $isOpen = ApprovalEngine::isOpen($request);

        return [
            'uuid' => $request->uuid,
            'number' => $request->number,
            'status' => $request->status,
            // approved, but the action no longer applied by then: why (null when it ran)
            'not_run_reason' => $request->not_run_reason,
            // a create's or an edit's values, each by its name on the form; null for any other action
            'creates' => isset($request->subject_meta['changes']) && ($request->subject_meta['base'] ?? null) === null,
            'changes' => isset($request->subject_meta['changes']) ? SaveChanges::present((array) $request->subject_meta['changes']) : null,
            // a batch or a file: how many it covers, the first ones, and once approved its run; null for one record
            'rows' => BatchRequests::present($request, $viewerId),
            'type' => self::type($type) + ['effect' => self::effectOf($type)],
            'subject' => self::subject($request),
            'requester' => $roster->user((int) $request->requester_id),
            'location' => self::location($request, $locationName),
            'note' => $request->reason,
            'created_at' => $request->created_at?->toIso8601String(),
            'current_step' => self::currentIndex($request, $steps),
            'steps' => $presented,
            'acting_for' => self::actingFor($acting, $roster),
            'can_complete' => ApprovalEngine::canComplete($request, $viewerId, $roster, $currentRoute),
            'can_cancel' => $isOpen && (int) $request->requester_id === $viewerId,
            'can_remind' => ApprovalEngine::canRemind($request, $viewerId, $roster),
        ];
    }

    /** The inbox row. */
    public static function row(RequestsModel $request, int $viewerId, ApprovalRoster $roster, Collection $stepsByType): array
    {
        $type = $request->relationLoaded('requestType') ? $request->requestType : RequestTypesModel::withoutGlobalScopes()->find($request->request_type_id);
        $steps = $stepsByType->get($request->request_type_id, collect());
        $subject = self::subject($request);

        return [
            'uuid' => $request->uuid,
            'number' => $request->number,
            'status' => $request->status,
            'type' => self::type($type),
            'subject' => ['kind' => $subject['kind'], 'ref' => $subject['ref'], 'label' => $subject['label'], 'id' => $subject['id'], 'path' => $subject['path']],
            'requester' => $roster->user((int) $request->requester_id),
            'location' => self::location($request, $request->relationLoaded('location') ? $request->location?->name : null),
            'note' => $request->reason,
            'created_at' => $request->created_at?->toIso8601String(),
            'current_step' => self::currentIndex($request, $steps),
            'step_states' => $steps->map(fn ($s) => self::stepState($request, (int) $s->step_no))->values()->all(),
            'can_act' => ApprovalEngine::actingFor($request, $viewerId, $roster) !== null,
        ];
    }

    public static function type(?RequestTypesModel $type): array
    {
        return [
            'uuid' => $type?->uuid,
            'name' => $type?->name,
            'code' => $type?->code,
            'icon' => self::iconOf($type),
        ];
    }

    public static function iconOf(?RequestTypesModel $type): ?string
    {
        if (! $type) {
            return null;
        }

        return ApprovalActions::forCode((string) $type->code)?->icon();
    }

    public static function effectOf(?RequestTypesModel $type): ?string
    {
        if (! $type) {
            return null;
        }

        return ApprovalActions::forCode((string) $type->code)?->effect();
    }

    /**
     * The organization route of each subject model that has its own page: path = route/{uuid}, or the route with %s
     * standing for the uuid ('accounts?transfer=%s'). A module adds its subjects from its provider:
     * RequestPresenter::$subjectRoutes[TasksModel::class] = 'tasks';
     *
     * @var array<class-string, string>
     */
    public static array $subjectRoutes = [];

    /**
     * {type, id, kind, ref, label, path} from the snapshot the gate froze (subject_meta). path is the record's page inside
     * the organization ("tasks/<uuid>", the web prefixes /{org}/), or null when the subject has no page yet.
     */
    public static function subject(RequestsModel $request): array
    {
        $meta = (array) $request->subject_meta;
        $id = isset($meta['id']) ? (string) $meta['id'] : ($request->subject_id !== null ? (string) $request->subject_id : null);
        $route = self::$subjectRoutes[(string) $request->subject_type] ?? self::moduleRoute($request, $meta);
        // a page is addressed by the record's uuid: when the snapshot has no id, the subject's own uuid (not its row id)
        $pathId = isset($meta['id']) ? (string) $meta['id'] : ($route ? self::uuidOf($request) : null);

        return [
            'type' => $meta['type'] ?? ($request->subject_type ? class_basename($request->subject_type) : null),
            'id' => $id,
            'kind' => $meta['kind'] ?? null,
            'ref' => $meta['ref'] ?? null,
            'label' => $meta['label'] ?? null,
            'path' => $route && $pathId ? self::path($route, $pathId) : null,
        ];
    }

    /** The record page of a module that says it has one (its "search" route); none once the request deleted the record. */
    private static function moduleRoute(RequestsModel $request, array $meta): ?string
    {
        $manifest = ModuleRegistry::enabled()[(string) ($meta['type'] ?? '')]['manifest'] ?? [];
        $gone = $request->status === RequestsModel::STATUS_APPROVED && $request->not_run_reason === null
            && $request->subject_id !== null && ! $request->subject()->exists();

        return $gone || ! isset($meta['id']) ? null : ($manifest['search']['route'] ?? null);
    }

    private static function uuidOf(RequestsModel $request): ?string
    {
        $type = (string) $request->subject_type;
        if ($request->subject_id === null || ! class_exists($type)) {
            return null;
        }
        $uuid = $type::query()->withoutGlobalScopes()->whereKey($request->subject_id)->value('uuid');

        return $uuid !== null ? (string) $uuid : null;
    }

    private static function path(string $route, string $id): string
    {
        if (str_contains($route, '%s')) {
            return sprintf($route, $id);
        }

        return $route === 'movements' ? $route : $route.'/'.$id;
    }

    public static function stepName(RequestTypeStepsModel $step): string
    {
        return $step->name !== null && trim($step->name) !== '' ? $step->name : 'Step '.$step->step_no;
    }

    /** 0-based index of the open step; the number of steps once approved. */
    public static function currentIndex(RequestsModel $request, Collection $steps): int
    {
        if ($request->status === RequestsModel::STATUS_APPROVED) {
            return $steps->count();
        }
        $index = $steps->search(fn ($s) => (int) $s->step_no === (int) $request->current_step);

        return $index === false ? 0 : (int) $index;
    }

    public static function stepState(RequestsModel $request, int $stepNo): string
    {
        $current = (int) $request->current_step;

        return match ($request->status) {
            RequestsModel::STATUS_APPROVED => 'done',
            RequestsModel::STATUS_CANCELED => $stepNo < $current ? 'done' : 'canceled',
            RequestsModel::STATUS_REJECTED => $stepNo < $current ? 'done' : ($stepNo === $current ? 'rejected' : 'waiting'),
            default => $stepNo < $current ? 'done' : ($stepNo === $current ? 'current' : 'waiting'),
        };
    }

    private static function location(RequestsModel $request, ?string $name): ?array
    {
        if (! $request->location_id) {
            return null;
        }
        $row = DB::table('locations')->where('id', $request->location_id)->first(['uuid', 'name']);

        return $row ? ['uuid' => $row->uuid, 'name' => $name ?? $row->name] : null;
    }

    private static function actingFor(?array $acting, ApprovalRoster $roster): ?array
    {
        if ($acting === null) {
            return null;
        }

        return $acting['self'] ? ['self' => true] : ['self' => false, 'for' => $roster->user((int) $acting['for']), 'until' => $acting['until']];
    }
}
