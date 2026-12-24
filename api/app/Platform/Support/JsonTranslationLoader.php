<?php

namespace App\Platform\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Translation\FileLoader;

/**
 * Reads a group from its {locale}/{group}.php and .json files in lang/ and each module's Lang/ (LangPaths), and lays a product's words
 * over it: the messages it replaces and its names for the platform's terms (Words).
 */
class JsonTranslationLoader extends FileLoader
{
    public function __construct(Filesystem $files, string $path, private readonly Words $words)
    {
        parent::__construct($files, $path);
    }

    public function load($locale, $group, $namespace = null): array
    {
        // Only intercept un-namespaced (app-level) group files
        if ($namespace !== null && $namespace !== '*') {
            return parent::load($locale, $group, $namespace);
        }
        if ($group === '*') {
            return $this->words->applyToSentences(parent::load($locale, $group, $namespace), $locale);
        }

        // the group's PHP files, then its JSON files, from lang/ and each module's Lang/ (a later path adds to an earlier)
        $lines = parent::load($locale, $group, $namespace);
        foreach ($this->paths as $path) {
            $jsonFile = "{$path}/{$locale}/{$group}.json";
            if (file_exists($jsonFile)) {
                $data = json_decode(file_get_contents($jsonFile), true);
                $lines = array_replace_recursive($lines, is_array($data) ? $data : []);
            }
        }

        return $this->words->apply($lines, $locale, $group);
    }
}
