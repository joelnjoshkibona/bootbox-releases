<?php

namespace App\Modules\Kernel\Content\Menus\Support;

/** The seeded menu titles in words. */
final class MenuWords
{
    /**
     * A seeded title in the user's language (lang/{locale}/menus.json; a product adds its own modules' in its words file,
     * "messages": { "menus.Clients": "Wateja" }). A title an admin typed has no entry and shows as it was typed.
     */
    public static function of(?string $title): ?string
    {
        $words = trans('menus');
        $word = is_array($words) ? ($words[(string) $title] ?? null) : null;

        return is_string($word) ? $word : $title;
    }
}
