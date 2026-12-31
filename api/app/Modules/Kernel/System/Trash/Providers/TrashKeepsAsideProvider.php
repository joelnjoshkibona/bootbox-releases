<?php

namespace App\Modules\Kernel\System\Trash\Providers;

use App\Modules\Kernel\System\Trash\Services\TrashKeepsAsideService;
use App\Modules\Kernel\System\Trash\Services\TrashModuleResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

/**
 * The modules that keep their deleted records aside (`"trash": { "keeps": "aside" }` in module.json): as one of their
 * records is deleted, it is copied for the trash. The module writes nothing but the declaration.
 */
class TrashKeepsAsideProvider extends ServiceProvider
{
    public function boot(): void
    {
        self::listen();
    }

    /** @param  list<string>|null  $only  module keys (a test's); null: every module that declares it */
    public static function listen(?array $only = null): void
    {
        foreach (TrashModuleResolver::aside() as $key => $declared) {
            if ($only === null || in_array($key, $only, true)) {
                $declared['class']::deleting(fn (Model $record) => app(TrashKeepsAsideService::class)->keep($key, $record));
            }
        }
    }
}
