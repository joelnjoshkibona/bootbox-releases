<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Platform\Forms\DeclaredFields;
use App\Platform\Support\HtmlSanitizerService;

/**
 * The optional Details fields of a location (contact, address, photo, directions), shared by
 * create and edit. The photo travels as a media uuid and is saved as photo_media_id.
 */
class LocationsFields
{
    public const DIRECTIONS_MAX = 600;

    /** @return array<string, array> */
    public static function rules(): array
    {
        return [
            'address' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'],
            'region' => ['nullable', 'string', 'max:255'],
            'country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            // a position is a pair: both or neither
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'opening_hours' => ['nullable', 'string', 'max:255'],
            'directions' => ['nullable', 'string', 'max:5000', function ($attribute, $value, $fail) {
                if ($value !== null && mb_strlen(trim(html_entity_decode(strip_tags($value)))) > self::DIRECTIONS_MAX) {
                    $fail(__('validation.max.string', ['attribute' => $attribute, 'max' => self::DIRECTIONS_MAX]));
                }
            }],
            'photo' => ['nullable', 'string', 'exists_in_org:media,uuid'],
            ...DeclaredFields::rules('Locations'), // fields other modules add (module.json record_fields)
        ];
    }

    /** Swaps the `photo` uuid for photo_media_id and sanitizes the directions; leaves absent keys absent. */
    public static function resolve(array $valid, ?LocationsModel $current = null): array
    {
        $valid = DeclaredFields::resolve('Locations', $valid, $current);

        if (array_key_exists('photo', $valid)) {
            $valid['photo_media_id'] = $valid['photo'] ? MediaModel::query()->where('uuid', $valid['photo'])->value('id') : null;
            unset($valid['photo']);
        }
        if (array_key_exists('directions', $valid) && $valid['directions'] !== null) {
            $text = trim(strip_tags($valid['directions']));
            $valid['directions'] = $text === '' ? null : app(HtmlSanitizerService::class)->sanitize($valid['directions']);
        }

        return $valid;
    }
}
