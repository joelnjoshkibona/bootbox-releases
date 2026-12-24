<?php

namespace App\Modules\Kernel\System\Logs\Jobs;

use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Modules\Kernel\System\Queue\BaseQueueJob;

class SaveRequestLog extends BaseQueueJob
{
    protected string $queueJobTypeKey = 'log.request';

    public function __construct(protected array $data) {}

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
