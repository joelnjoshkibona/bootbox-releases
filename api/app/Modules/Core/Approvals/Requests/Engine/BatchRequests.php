<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Platform\Actions\ActionGate;
use App\Platform\Actions\PendingBatch;
use App\Platform\Services\BulkRuns;
use App\Platform\Services\ImportRuns;
use App\Platform\Services\ModuleImports;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Many records in one request (a batch, or a file to import): decided as a whole on the action's own workflow. The
 * records it covers are in request_rows; how it is run is kept in subject_meta['batch']. Once approved it is run in the
 * background as the user who asked, each record checked again there. A file that creates and changes, while both wait,
 * leads from the first approval to a second request, and is run after that one.
 */
final class BatchRequests
{
    use RunsAsRequester;

    public const ROWS = 'request_rows';

    /** The first rows a request names at once; the rest are asked for by page. */
    public const FIRST = 5;

    public static function of(RequestsModel $request): ?array
    {
        return ((array) $request->subject_meta)['batch'] ?? null;
    }

    /** Asked for (`_approval` in the body): the request it becomes, 202; else 409 with what it covers. */
    public function ask(PendingBatch $batch): array
    {
        $gate = app(ApprovalGateService::class);
        $code = "{$batch->module}.{$batch->keys[0]}";
        $action = ApprovalActions::for($code);
        $type = $gate->workflow($action, $batch->sample) ?? throw new \LogicException('No approval workflow applies to this batch.');
        [$rows, $leftOut] = $this->withoutAsked($batch, (int) $type->id);
        if ($rows === []) {
            return Helpers::error(__('There is nothing to ask for: :record: :reason', ['record' => $leftOut[0]['label'], 'reason' => $leftOut[0]['reason']]), 422, ['skipped' => $leftOut]);
        }
        $label = $batch->run['kind'] === 'bulk' ? count($rows).(count($rows) === 1 ? ' record' : ' records') : $batch->label;
        $asked = request()->input('_approval');
        if (is_array($asked)) {
            $note = mb_substr(trim((string) ($asked['note'] ?? '')), 0, 2000);
            $request = $this->submit((int) $type->id, $batch->module, $label, $note === '' ? null : $note, $batch->locationId, (int) Auth::id(), $rows, $batch->run + [
                'count' => count($rows), 'permissions' => $batch->permissions,
                'approved' => [], 'asks' => array_map(fn ($key) => "{$batch->module}.{$key}", $batch->keys),
            ]);
            if ($batch->run['kind'] === 'import') {
                app(ModuleImports::class)->hold((string) $batch->run['token']);
            }

            return Helpers::success(['approval_request' => $gate->present($request)], 'Request sent', 202);
        }

        return Helpers::error('This needs approval.', 409, [
            'approval' => true, 'action' => $code, 'subject_type' => $batch->module, 'subject_id' => null, 'label' => $label, 'open' => null,
            'preview' => $gate->preview($action, null, $type, $label, $batch->locationId),
            'creates' => false, 'changes' => [],
            'rows' => ['count' => count($rows), 'first' => array_map(fn ($r) => ['label' => $r['label'], 'note' => $r['note'] ?? null], array_slice($rows, 0, self::FIRST)), 'left_out' => $leftOut, 'asked_next' => count($batch->keys) > 1],
        ]);
    }

    /** @return array{count: int, first: list<array{label: string, note: ?string}>, file: bool, run: ?string, outcome: ?array, next: ?array{uuid: string, number: string}} what a request's page shows of it */
    public static function present(RequestsModel $request, int $viewerId): ?array
    {
        $batch = self::of($request);
        if ($batch === null) {
            return null;
        }
        $sees = (int) $request->requester_id === $viewerId || ($viewerId === (int) Auth::id() && Gate::allows('permission', ['QueueManager.view']));
        $next = isset($batch['next']) ? RequestsModel::query()->where('uuid', $batch['next'])->first(['uuid', 'number']) : null;

        $runs = $batch['kind'] === 'import' ? ImportRuns::class : BulkRuns::class;

        return ['count' => (int) $batch['count'], 'first' => self::rows($request, 1, self::FIRST)->all(), 'file' => $batch['kind'] === 'import',
            'run' => $sees ? ($batch['run'] ?? null) : null, // its page is the one who asked's own
            'outcome' => isset($batch['run']) && app()->bound($runs) ? app($runs)->outcome((string) $batch['run']) : null, 'next' => $next?->only(['uuid', 'number'])];
    }

    /** @return Collection<int, array{label: string, note: ?string}> */
    public static function rows(RequestsModel $request, int $page, int $perPage): Collection
    {
        return DB::table(self::ROWS)->where('request_id', $request->id)->orderBy('id')->forPage($page, $perPage)->get(['label', 'note'])->map(fn ($r) => (array) $r);
    }

    public function onRequestApproved(RequestsModel $request): void
    {
        $batch = self::of($request);
        try {
            $user = $this->requester($request);
            if (! is_string($user) && ! self::as($user, fn () => collect($batch['permissions'])->every(fn ($p) => Gate::allows('permission', [$p])))) {
                $user = __('The user who asked may no longer do this.');
            }
            if (is_string($user)) {
                throw new ActionNotRun($user);
            }
        } catch (ActionNotRun $e) {
            $this->forget($batch);

            throw $e;
        }
        $code = array_shift($batch['asks']);
        $batch['approved'][] = $code;
        while ($batch['asks'] !== []) { // what else of it waits, if it still does
            $type = self::as($user, fn () => app(ApprovalGateService::class)->workflow(ApprovalActions::for($batch['asks'][0])));
            if ($type !== null) {
                $rows = DB::table(self::ROWS)->where('request_id', $request->id)->orderBy('id')->get(['label', 'note', 'record_uuid as uuid'])->map(fn ($r) => (array) $r)->all();
                $meta = (array) $request->subject_meta;
                $next = $this->submit((int) $type->id, (string) $meta['type'], (string) $meta['label'], $request->reason, $request->location_id ? (int) $request->location_id : null, (int) $user->id, $rows, $batch);
                $this->keep($request, ['next' => $next->uuid]);

                return;
            }
            $batch['approved'][] = array_shift($batch['asks']);
        }
        // after the decision is saved: the run is another piece of work, and nothing of it is held open by this one
        DB::afterCommit(function () use ($request, $batch, $user) {
            try {
                $run = self::as($user, fn () => $this->start($batch, $request));
                $this->keep($request, ['run' => $run]);
            } catch (ApplicationException|\RuntimeException $e) {
                $this->forget($batch);
                $request->update(['not_run_reason' => $e->getMessage()]);
            }
        });
    }

    public function onRequestRejected(RequestsModel $request): void
    {
        $this->forget(self::of($request));
    }

    public function onRequestCanceled(RequestsModel $request): void
    {
        $this->forget(self::of($request));
    }

    /** Starts it, and answers its run's uuid; with no module that keeps runs, it is done here, at once (null). */
    private function start(array $batch, RequestsModel $request): ?string
    {
        if ($batch['kind'] === 'import') {
            $plan = ['approved' => $batch['approved']] + (array) $batch['plan'];
            $module = (string) ((array) $request->subject_meta)['type'];
            if (app()->bound(ImportRuns::class)) {
                return (string) app(ImportRuns::class)->start($module, (string) $batch['token'], $plan, $batch['permission'] ?? null)['uuid'];
            }
            app(ModuleImports::class)->import($module, (string) $batch['token'], $plan, CurrentOrganization::instance()->id());
            $this->forget($batch);

            return null;
        }
        $ids = DB::table(self::ROWS)->where('request_id', $request->id)->orderBy('id')->pluck('record_uuid')->all();
        if (app()->bound(BulkRuns::class)) {
            return (string) app(BulkRuns::class)->start((string) $batch['list_service'], (string) $batch['action'], $ids, (array) $batch['context'], ['mode' => 'ids', 'label' => $batch['label'] ?? null, 'approved' => $batch['approved']])['uuid'];
        }
        $answer = ActionGate::approved($batch['approved'], fn () => app((string) $batch['list_service'])->runningInBackground()->execute_bulkAction(['action' => $batch['action'], 'mode' => 'ids', 'ids' => $ids, 'context' => $batch['context']]));
        if (! ($answer['status'] ?? false)) {
            throw new ApplicationException((string) ($answer['message'] ?? __('The action could not be done.')));
        }

        return null;
    }

    private function submit(int $type, string $module, string $label, ?string $note, ?int $locationId, int $requesterId, array $rows, array $batch): RequestsModel
    {
        return DB::transaction(function () use ($type, $module, $label, $note, $locationId, $requesterId, $rows, $batch) {
            $request = app(ApprovalService::class)->submit(null, $type, [], null, $note, $locationId, ['label' => $label, 'type' => $module, 'kind' => $module, 'batch' => $batch], $requesterId);
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table(self::ROWS)->insert(array_map(fn ($r) => ['request_id' => $request->id, 'record_uuid' => $r['uuid'] ?? null, 'label' => mb_substr((string) $r['label'], 0, 255), 'note' => isset($r['note']) ? mb_substr((string) $r['note'], 0, 255) : null], $chunk));
            }

            return $request;
        });
    }

    /**
     * The batch without the records that already wait for the same approval, alone or in another batch.
     *
     * @return array{0: list<array>, 1: list<array{label: string, reason: string}>}
     */
    private function withoutAsked(PendingBatch $batch, int $typeId): array
    {
        if ($batch->sample === null) {
            return [$batch->rows, $batch->leftOut];
        }
        $open = fn () => RequestsModel::query()->where('request_type_id', $typeId)->whereIn('status', [RequestsModel::STATUS_SUBMITTED, RequestsModel::STATUS_IN_REVIEW]);
        $numbers = [];
        foreach (array_chunk($batch->rows, 500) as $chunk) {
            $uuids = array_column($chunk, 'uuid', 'id');
            foreach ($open()->where('subject_type', $batch->sample::class)->whereIn('subject_id', array_map('strval', array_keys($uuids)))->get(['subject_id', 'number']) as $r) {
                $numbers[$uuids[$r->subject_id]] = $r->number;
            }
            $numbers += DB::table(self::ROWS)->joinSub($open()->select(['id', 'number']), 'r', 'r.id', '=', self::ROWS.'.request_id')->whereIn('record_uuid', $uuids)->pluck('number', 'record_uuid')->all();
        }
        [$rows, $leftOut] = [[], $batch->leftOut];
        foreach ($batch->rows as $row) {
            isset($numbers[$row['uuid']]) ? $leftOut[] = ['label' => $row['label'], 'reason' => __('It already waits for approval (:number).', ['number' => $numbers[$row['uuid']]])] : $rows[] = $row;
        }

        return [$rows, $leftOut];
    }

    private function keep(RequestsModel $request, array $more): void
    {
        $meta = (array) $request->subject_meta;
        $request->update(['subject_meta' => ['batch' => $more + $meta['batch']] + $meta]);
    }

    /** The file waited for this request: it goes with it. */
    private function forget(array $batch): void
    {
        if ($batch['kind'] === 'import') {
            app(ModuleImports::class)->forget((string) $batch['token']);
        }
    }
}
