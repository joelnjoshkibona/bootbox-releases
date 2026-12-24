<?php

namespace App\Modules\Kernel\System\Logs\Jobs;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\System\Queue\BaseQueueJob;

class SaveActivityLog extends BaseQueueJob
{
    protected string $queueJobTypeKey = 'log.activity';

    public function __construct(protected array $data)
    {
        // the entry belongs to the organization the action happened in; captured now, since the job may run later.
        $this->data['organization_id'] ??= CurrentOrganization::instance()->id();
    }

    public function execute(): void
    {
        ActivityLogsModel::query()->create($this->data);
    }

    public function getDispatchData(): array
    {
        return ['data' => $this->data];
    }

    public function getRunPayload(): ?array
    {
        // Full data forwarded. Key fields for dashboard: module, action.
        return $this->data;
    }
}
