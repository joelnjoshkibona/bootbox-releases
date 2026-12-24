<?php

use App\Modules\Kernel\System\Queue\PriorityQueueServiceProvider;
use App\Platform\Modules\ApplicationServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    ApplicationServiceProvider::class,
    PriorityQueueServiceProvider::class,
];
