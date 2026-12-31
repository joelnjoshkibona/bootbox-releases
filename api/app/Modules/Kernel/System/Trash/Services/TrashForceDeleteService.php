<?php

namespace App\Modules\Kernel\System\Trash\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Content\Media\Services\MediaDeleteCheckService;
use App\Platform\Support\AppLog;
use App\Platform\Support\Helpers;
use App\Platform\Support\Refusals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Delete for good (Trash.purge, behind the YES gate on the web): one record, or the whole trash the caller sees
 * (Empty trash). A file a module's record still points at ("media_references") stays, as in the Media delete; a
 * record the database still needs (a foreign key) stays too, and the answer says how many stayed.
 */
class TrashForceDeleteService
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
        if ($refusal = $this->refusal($record)) {
            return Helpers::error($refusal['message'], 422, $refusal['data']);
        }

        try {
            $this->erase($record);
            AppLog::info('Trash', 'erase', 'A record was deleted for good', ['record_module' => $key, 'uuid' => $uuid, 'user_id' => Auth::id()]);

            return Helpers::success(null, __('messages.force_deleted', ['resource' => 'Record']));
        } catch (\Throwable $e) {
            Refusals::rethrow($e);
            AppLog::error('Trash', 'erase.failed', 'A record could not be deleted for good', ['record_module' => $key, 'uuid' => $uuid] + AppLog::reason($e));

            return Helpers::error(__('messages.force_delete_failed'), 500);
        }
    }

    /** Empty trash: every deleted record the caller may see, but those their module keeps until deleted one by one. */
    public function emptyTrash(): array
    {
        $deleted = 0;
        $kept = 0;
        $left = 0;
        foreach ($this->records->modules() as $key => $class) {
            if ($this->records->keepDays($key) === null) {
                $left += $this->records->query($class, $key)->count();

                continue;
            }
            foreach ($this->records->query($class, $key)->lazyById(200) as $record) {
                $this->refusal($record) === null && $this->tryErase($record, $key) ? $deleted++ : $kept++;
            }
        }
        AppLog::info('Trash', 'empty', 'The trash was emptied', ['deleted' => $deleted, 'kept' => $kept, 'kept_until_deleted' => $left, 'user_id' => Auth::id()]);

        return Helpers::success(['deleted' => $deleted, 'kept' => $kept, 'kept_until_deleted' => $left], $kept ? __(':deleted record(s) deleted for good, :kept kept.', ['deleted' => $deleted, 'kept' => $kept]) : __(':deleted record(s) deleted for good.', ['deleted' => $deleted]));
    }

    /** Why this record may not go for good, or null. */
    public function refusal(Model $record): ?array
    {
        return $record instanceof MediaModel ? app(MediaDeleteCheckService::class)->refusal($record) : null;
    }

    public function erase(Model $record): void
    {
        DB::transaction(fn () => $record->forceDelete());
    }

    /** Erase, logging (not throwing) a record the database refuses. */
    public function tryErase(Model $record, string $key): bool
    {
        try {
            $this->erase($record);

            return true;
        } catch (\Throwable $e) {
            AppLog::warning('Trash', 'erase.kept', 'A record in the trash could not be deleted for good', ['record_module' => $key, 'uuid' => $record->getAttribute('uuid')] + AppLog::reason($e));

            return false;
        }
    }
}
