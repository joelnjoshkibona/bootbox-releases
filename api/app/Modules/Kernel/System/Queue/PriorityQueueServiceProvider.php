<?php

namespace App\Modules\Kernel\System\Queue;

use App\Modules\Kernel\System\Queue\Driver\PriorityDatabaseConnector;
use Illuminate\Support\ServiceProvider;

class PriorityQueueServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app['queue']->addConnector('priority-database', function () {
            return new PriorityDatabaseConnector($this->app['db']);
        });
    }
}
