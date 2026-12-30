<?php

namespace App\Modules\Kernel\System\Logs\Jobs;

use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Modules\Kernel\System\Queue\BaseQueueJob;

class SaveRequestLog extends BaseQueueJob
{
    protected string $queueJobTypeKey = 'log.request';

    public function __construct(protected array $data)
    {
        $this->afterCommit = false; // a log needs no saved record, and a save that fails must keep its entry
    }

    public function execute(): void
    {
        RequestLogsModel::query()->create($this->data);
    }

    public function getDispatchData(): array
    {
        return ['data' => $this->data];
    }

    public function getRunPayload(): ?array
    {
        // Full data forwarded. Key fields for dashboard: url, method, status_code.
        return $this->data;
    }
}
