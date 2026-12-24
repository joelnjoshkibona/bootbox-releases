<?php

namespace App\Modules\Kernel\System\Queue\Driver;

use Illuminate\Queue\Connectors\DatabaseConnector;

class PriorityDatabaseConnector extends DatabaseConnector
{
    public function connect(array $config)
    {
        return new PriorityDatabaseQueue(
            $this->connections->connection($config['connection'] ?? null),
            $config['table'],
            $config['queue'],
            $config['retry_after'] ?? 60,
            $config['after_commit'] ?? false,
        );
    }
}
