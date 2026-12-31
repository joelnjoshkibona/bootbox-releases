<?php

namespace App\Modules\Kernel\System\Trash\Services;

use App\Modules\Kernel\System\Trash\TrashKeptModel;
use App\Platform\Modules\References;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\AppLog;
use App\Platform\Support\BatchOutcome;
use App\Platform\Support\Helpers;
use App\Platform\Support\Refusals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Restore: the record goes back where it was, with the records deleted in the same request that are still in the
 * trash ("Restore puts everything back"). One transaction: everything comes back or nothing does.
 */
class TrashRestoreService
{
    public function __construct(private TrashRecordsService $records) {}

    public function execute(string $module, string $uuid): array
    {
        $resolved = $this->records->resolve($module);
        if (! $resolved) {
            return Helpers::error(__('messages.not_found', ['resource' => $module]), 404);
        }
        [$key, $class] = $resolved;

        $record = $this->records->find($class, $uuid, $key);
        if (! $record) {
            return Helpers::error('Record not found in trash', 404);
        }
        $companions = $this->records->companions($key, $record);

        DB::beginTransaction();
        try {
            $record->restore();
            foreach ($companions as [, $other]) {
                $other->restore();
            }
            foreach ([$record, ...array_column($companions, 1)] as $restored) {
                $this->refuseWithoutItsParent($restored);
            }
            DB::commit();
            AppLog::info('Trash', 'restore', 'A record was restored from the trash', ['record_module' => $key, 'uuid' => $uuid, 'with' => count($companions), 'user_id' => Auth::id()]);

            $with = collect($companions)->countBy(fn ($c) => $c[0])->map(fn ($n, $k) => ['module' => $k, 'module_label' => Str::headline($k), 'count' => $n])->values()->all();

            return Helpers::success(['uuid' => $record->uuid, 'label' => $this->records->label($record), 'with' => $with], __('messages.restored', ['resource' => 'Record']));
        } catch (ApplicationException|ValidationException $e) {
            // The module says why it may not come back (its name is taken, its parent is gone): the user reads that.
            DB::rollBack();
            AppLog::info('Trash', 'restore.refused', 'A record was not restored from the trash', ['record_module' => $key, 'uuid' => $uuid, 'user_id' => Auth::id()]);

            return Helpers::error($e->getMessage(), 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Refusals::rethrow($e);
            AppLog::error('Trash', 'restore.failed', 'A record could not be restored', ['record_module' => $key, 'uuid' => $uuid] + AppLog::reason($e));

            return Helpers::error(__('messages.restore_failed'), 500);
        }
    }

    /** A record never comes back pointing at one that is still in the trash (its item without its category). */
    private function refuseWithoutItsParent(Model $record): void
    {
        // a record kept aside is back as the row it was: its table and its values are the copy's
        [$table, $values] = $record instanceof TrashKeptModel ? [$record->record_table, $record->record] : [$record->getTable(), $record->getAttributes()];
        foreach (References::from($table) as ['module' => $module, 'column' => $column]) {
            $class = TrashModuleResolver::resolve($module);
            $id = $values[$column] ?? null;
            $parent = match (true) {
                ! $class || ! $id => null,
                $class === TrashKeptModel::class => TrashKeptModel::onlyTrashed()->where(['module' => $module, 'record_id' => $id])->first(),
                default => $class::withoutGlobalScopes()->whereNotNull('deleted_at')->find($id),
            };
            if ($parent !== null) {
                throw new ApplicationException(__('messages.restore_parent_first', ['parent' => $this->records->label($parent)]));
            }
        }
    }

    /**
     * Restore many records of one module, each in its own transaction (BatchOutcome), with their companions.
     */
    public function executeBulk(string $module, array $uuids): array
    {
        if (! $this->records->resolve($module)) {
            return Helpers::error(__('messages.not_found', ['resource' => $module]), 404);
        }

        $outcome = new BatchOutcome;
        $outcome->mode = 'ids';
        foreach ($uuids as $uuid) {
            $result = $this->execute($module, (string) $uuid);
            $result['status'] ? $outcome->recordSuccess($uuid) : $outcome->recordFailure($uuid, $result['message']);
        }

        AppLog::info('Trash', 'restore.bulk', 'Records restored from the trash', ['record_module' => $module, 'succeeded' => $outcome->succeeded_count, 'failed' => $outcome->failed_count, 'user_id' => Auth::id()]);

        return Helpers::success(
            $outcome->toArray(),
            "{$outcome->succeeded_count} record(s) restored".($outcome->failed_count > 0 ? ", {$outcome->failed_count} failed" : '').'.',
            $outcome->failed_count === 0 ? 200 : 207
        );
    }
}
