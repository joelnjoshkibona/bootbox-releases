<?php

namespace App\Modules\Kernel\System\Logs\Traits;

use App\Modules\Kernel\Access\Auth\Contracts\DelegatedRights;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\System\Logs\Jobs\SaveActivityLog;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\RequestContext;
use Illuminate\Database\Eloquent\Model;

trait HasHistory
{
    protected static function bootHasHistory()
    {
        static::created(function (Model $model) {
            SaveActivityLog::dispatch([
                'request_id' => request()->header('X-Request-ID') ?? hrtime(true),
                'event_sequence' => RequestContext::nextSequence(),
                'occurred_at' => RequestContext::getOccurredAt(),
                'module' => class_basename($model),
                'action' => 'create',
                'message' => 'create',
                'type' => 'SYS_LOG',
                'new_data' => json_encode($model->toArray()),
                'user_id' => auth()->id() ?? UsersModel::SYSTEM,
                'on_behalf_of_user_id' => app(DelegatedRights::class)->usedFor(), // done on a delegator's rights
            ]);
        });

        static::updated(function ($model) {
            SaveActivityLog::dispatch([
                'request_id' => request()->header('X-Request-ID') ?? hrtime(true),
                'event_sequence' => RequestContext::nextSequence(),
                'occurred_at' => RequestContext::getOccurredAt(),
                'module' => class_basename($model),
                'action' => 'update',
                'message' => 'update',
                'type' => 'SYS_LOG',
                // The model's own raw original attributes bypassed $hidden
                // and any toArray() override entirely -- Logs.view /
                // QueueManager.view holders (this
                // same array also feeds queue_job_runs.payload) could read
                // a user's password hash, an OTP code, or a previous
                // password-setting value straight out of old_data. Rebuild
                // a real instance from the original raw attributes so it
                // serializes through the SAME toArray() the model itself
                // defines -- setRawAttributes() also resets the cast cache,
                // so casts/appends behave exactly as they would for a
                // freshly-loaded row.
                'old_data' => json_encode((clone $model)->setRawAttributes($model->getRawOriginal())->toArray()),
                'new_data' => json_encode($model->toArray()),
                'user_id' => auth()->id() ?? UsersModel::SYSTEM,
                'on_behalf_of_user_id' => app(DelegatedRights::class)->usedFor(), // done on a delegator's rights
            ]);
        });

        static::deleted(function ($model) {
            SaveActivityLog::dispatch([
                'request_id' => request()->header('X-Request-ID') ?? hrtime(true),
                'event_sequence' => RequestContext::nextSequence(),
                'occurred_at' => RequestContext::getOccurredAt(),
                'module' => class_basename($model),
                'action' => 'delete',
                'message' => 'delete',
                'type' => 'SYS_LOG',
                'old_data' => json_encode($model->toArray()),
                'user_id' => auth()->id() ?? UsersModel::SYSTEM,
                'on_behalf_of_user_id' => app(DelegatedRights::class)->usedFor(), // done on a delegator's rights
            ]);
        });
    }

    public function history()
    {
        return ActivityLogsModel::query()->where('module', class_basename($this))
            ->where('record_id', (string) $this->getKey())
            ->orderBy('created_at', 'desc')
            ->get();
    }
}
