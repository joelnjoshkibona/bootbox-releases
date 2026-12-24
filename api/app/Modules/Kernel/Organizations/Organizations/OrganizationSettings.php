<?php

namespace App\Modules\Kernel\Organizations\Organizations;

use App\Modules\Kernel\System\Settings\SettingsModel;

/** writes an organization's own override of an app-wide setting (branding, require_2fa, ...). */
class OrganizationSettings
{
    /** Set $key for the current organization; the row is created from the app-wide row on first write. */
    public static function put(string $key, string $value): void
    {
        $base = SettingsModel::withoutGlobalScopes()->whereNull('organization_id')->where('key', $key)->firstOrFail();
        $base->rowForCurrentOrganization()->update(['value' => $value]);
        SettingsModel::bustCache();
    }

    /** the six preset accents. An organization may also pick any `#rrggbb` as well (AccentTokens). */
    public const ACCENTS = ['teal', 'blue', 'violet', 'rose', 'amber', 'slate'];

    /**
     * The accent a new organization gets: `accent` in the product's own brand/brand.json (a preset key or a `#rrggbb`;
     * new_product.py --accent writes it), blue when the file is missing or names no accent.
     */
    public static function defaultAccent(): string
    {
        static $accent = null;
        if ($accent === null) {
            $file = base_path('brand/brand.json');
            $brand = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            $accent = is_array($brand) && AccentTokens::isAccent($brand['accent'] ?? null) ? strtolower((string) $brand['accent']) : 'blue';
        }

        return $accent;
    }

    /** the one refusal; a color that fails contrast is adjusted, never refused. */
    public static function accentRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! AccentTokens::isAccent($value)) {
                $fail(__('Pick a preset or a color like #166445.'));
            }
        };
    }

    /** The branding fields for an accent: what was picked (a color in lower case) and its derived tokens. */
    public static function accentFields(string $accent): array
    {
        $accent = AccentTokens::normalize($accent);

        return ['accent' => $accent, 'accent_tokens' => AccentTokens::derive($accent)];
    }

    /** The tokens to paint for a stored branding row: the stored ones, else derived (rows saved before any color was allowed stored only a key). */
    public static function tokensOf(array $branding): ?array
    {
        $accent = $branding['accent'] ?? null;
        $stored = $branding['accent_tokens'] ?? null;
        if (is_array($stored) && ($stored['value'] ?? null) === $accent) {
            return $stored;
        }

        return is_string($accent) ? AccentTokens::derive($accent) : null;
    }

    /** Sets the accent and keeps whatever else the organization's own branding row holds (logo, email footer). */
    public static function putBranding(?string $accent): void
    {
        $own = SettingsModel::withoutGlobalScopes()->where('organization_id', CurrentOrganization::instance()->id())->where('key', 'branding')->value('value');
        $branding = is_string($own) ? (json_decode($own, true) ?: []) : (is_array($own) ? $own : []);
        $fields = $accent === null ? ['accent' => null, 'accent_tokens' => null] : static::accentFields($accent);

        static::put('branding', json_encode(array_merge($branding, $fields)));
    }
}
