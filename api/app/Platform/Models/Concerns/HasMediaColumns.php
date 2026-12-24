<?php

namespace App\Platform\Models\Concerns;

use App\Modules\Kernel\Content\Media\MediaModel;

/**
 * columns that hold a file from the Media library. The model declares them by name, with what they accept:
 *
 *     public const MEDIA = ['photo' => 'image'];
 *
 * Each is stored as `<name>_media_id` and travels as `<name>`, the media's uuid: setting `photo` to a uuid (or
 * null) stores the id, and the record's array shows `photo` as the uuid, never the id. The rules check the uuid
 * (`exists_in_org:media,uuid`); `module.json`'s `media_references` keeps a used file from being deleted.
 */
trait HasMediaColumns
{
    public function setAttribute($key, $value)
    {
        if (array_key_exists($key, static::MEDIA)) {
            $id = $value === null || $value === '' ? null : MediaModel::query()->where('uuid', (string) $value)->value('id');

            return parent::setAttribute("{$key}_media_id", $id);
        }

        return parent::setAttribute($key, $value);
    }

    public function attributesToArray()
    {
        $out = parent::attributesToArray();
        foreach (array_keys(static::MEDIA) as $name) {
            if (! array_key_exists("{$name}_media_id", $out)) {
                continue;
            }
            $id = $out["{$name}_media_id"];
            unset($out["{$name}_media_id"]);
            // never cached across records: ids are the database's, and a long-running worker (or a test run) outlives them
            $out[$name] = $id === null ? null : MediaModel::withTrashed()->whereKey($id)->value('uuid');
        }

        return $out;
    }

    /** The media a column links to (for the details page's name, size and type). */
    public function mediaOf(string $name): ?MediaModel
    {
        $id = $this->getAttribute("{$name}_media_id");

        return $id === null ? null : MediaModel::query()->find($id);
    }
}
