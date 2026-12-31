<?php

namespace App\Modules\Kernel\System\Trash\Services;

use App\Platform\Support\Helpers;
use Illuminate\Support\Str;

/** The modules whose deleted records the caller may see, with how many are in the trash. */
class TrashModulesService
{
    public function __construct(private TrashRecordsService $records) {}

    public function execute(): array
    {
        $modules = [];
        foreach ($this->records->modules() as $key => $class) {
            $modules[] = ['key' => $key, 'label' => Str::headline($key), 'count' => $this->records->query($class, $key)->count()];
        }

        return Helpers::success($modules, __('messages.list_retrieved', ['resource' => 'Trash modules']));
    }
}
