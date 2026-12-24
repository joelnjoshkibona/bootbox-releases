<?php

namespace App\Platform\Support;

use App\Platform\Modules\ModuleRegistry;

/**
 * Where the API's words are: lang/ (what serves no single module: messages, mail, terms, the framework's own) and
 * each module's Lang/ folder (its own words: Auth's auth.php, Reports' reports.php). The translator reads them all,
 * so a key keeps its group (`__('reports.total')`) wherever its file sits; a module's file adds to the shared one of
 * the same name, key by key.
 */
class LangPaths
{
    /** @return list<string> lang/ first, then every module's Lang/ (switched on or not, like its tables) */
    public static function all(): array
    {
        $paths = [lang_path()];
        foreach (ModuleRegistry::all() as $module) {
            if (is_dir($module['dir'].'/Lang')) {
                $paths[] = $module['dir'].'/Lang';
            }
        }

        return $paths;
    }

    /** @return list<string> every words file of one language, .php and .json, wherever it sits */
    public static function files(string $locale): array
    {
        $files = [];
        foreach (self::all() as $path) {
            array_push($files, ...(glob("{$path}/{$locale}/*.{php,json}", GLOB_BRACE) ?: []));
        }

        return $files;
    }
}
