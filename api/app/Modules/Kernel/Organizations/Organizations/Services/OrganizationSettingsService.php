<?php

namespace App\Modules\Kernel\Organizations\Organizations\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Organizations\Organizations\OrganizationSettings;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\HtmlSanitizerService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * GET / PATCH /organization/settings. The organization's own settings: reads the
 * effective value of each key (its override row, else the app-wide default); a PATCH changes exactly
 * ONE key, validated by its type, and writes the organization's override row.
 */
class OrganizationSettingsService
{
    public const SESSION_TIMEOUTS = [30, 120, 480];

    /** minutes away before the phone app locks (0 = never). */
    public const APP_LOCKS = [0, 1, 5, 15];

    /** Chart views each question type offers, first = the built-in default (prototype TYPE_VIEWS). */
    public const TYPE_VIEWS = [
        'single_choice' => ['bars', 'donut', 'table'],
        'dropdown' => ['bars', 'donut', 'table'],
        'true_false' => ['donut', 'bars', 'table'],
        'multi_choice' => ['bars', 'table'],
        'linear_scale' => ['columns', 'bars', 'table'],
        'rating' => ['summary', 'columns', 'table'],
        'choice_grid' => ['stacked', 'heatmap', 'table'],
        'checkbox_grid' => ['heatmap', 'table'],
        // text and file answers are read as a list (the answers endpoint); a date is a columns chart or a table.
        'short_text' => ['list'],
        'long_text' => ['list'],
        'file' => ['list'],
        'date' => ['columns', 'table'],
        // a number is a distribution (columns over nice bins) or a table of them.
        'number' => ['columns', 'table'],
    ];

    public const BRANDING_KEYS = ['accent', 'logo_media_uuid', 'email_footer_html'];

    /** @return array<string, mixed> */
    public function show(): array
    {
        $organization = Organizations::find((int) CurrentOrganization::instance()->id());
        $branding = array_merge(['accent' => null, 'logo_media_uuid' => null, 'email_footer_html' => ''], (array) SettingsModel::getSetting('branding', []));
        $branding['accent_tokens'] = OrganizationSettings::tokensOf($branding);
        $quiet = array_merge(['on' => true, 'from' => '20:00', 'to' => '07:00'], (array) SettingsModel::getSetting('quiet_hours', []));

        return [
            'name' => $organization?->name,
            'slug' => $organization?->slug,
            'timezone' => $timezone = (string) SettingsModel::getSetting('timezone', 'Africa/Dar_es_Salaam'),
            // the zone's short name for "20:00 to 07:00 EAT" ("+03" where the zone has none), and every zone to choose from
            'timezone_abbr' => $this->abbreviation($timezone),
            'timezones' => $this->timezones(),
            'session_timeout_minutes' => (int) SettingsModel::getSetting('session_lifetime', 120),
            'app_lock_minutes' => (int) SettingsModel::getSetting('app_lock_minutes', 0),
            'branding' => $branding,
            'require_2fa' => (bool) SettingsModel::getSetting('require_2fa', false),
            'quiet_hours' => $quiet,
            'summary_view_defaults' => (object) (array) SettingsModel::getSetting('summary_view_defaults', []),
            'members_without_2fa' => $this->membersWithoutTwoFactor(),
        ];
    }

    /** @return array<string, mixed> the settings after the change */
    public function update(array $data): array
    {
        $keys = array_keys($data);
        if (count($keys) !== 1) {
            throw ValidationException::withMessages(['key' => [__('Change one setting at a time.')]]);
        }
        $key = $keys[0];

        match ($key) {
            'timezone' => $this->saveTimezone($data),
            'session_timeout_minutes' => $this->saveSessionTimeout($data),
            'app_lock_minutes' => $this->saveAppLock($data),
            'require_2fa' => $this->saveRequire2fa($data),
            'quiet_hours' => $this->saveQuietHours($data),
            'summary_view_defaults' => $this->saveSummaryViews($data),
            'branding' => $this->saveBranding($data),
            default => throw ValidationException::withMessages([$key => [__('This setting cannot be changed.')]]),
        };

        return $this->show();
    }

    private function saveTimezone(array $data): void
    {
        $valid = validator($data, ['timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())]])->validate();
        OrganizationSettings::put('timezone', $valid['timezone']);
    }

    private function saveSessionTimeout(array $data): void
    {
        $valid = validator($data, ['session_timeout_minutes' => ['required', 'integer', Rule::in(self::SESSION_TIMEOUTS)]])->validate();
        OrganizationSettings::put('session_lifetime', (string) $valid['session_timeout_minutes']);
    }

    private function saveAppLock(array $data): void
    {
        $valid = validator($data, ['app_lock_minutes' => ['required', 'integer', Rule::in(self::APP_LOCKS)]])->validate();
        OrganizationSettings::put('app_lock_minutes', (string) $valid['app_lock_minutes']);
    }

    private function saveRequire2fa(array $data): void
    {
        $valid = validator($data, ['require_2fa' => ['required', 'boolean']])->validate();
        OrganizationSettings::put('require_2fa', $valid['require_2fa'] ? 'true' : 'false');
    }

    private function saveQuietHours(array $data): void
    {
        $hour = ['required', 'string', 'regex:/^([01]\d|2[0-3]):00$/'];
        $valid = validator($data, ['quiet_hours' => ['required', 'array'], 'quiet_hours.on' => ['required', 'boolean'], 'quiet_hours.from' => $hour, 'quiet_hours.to' => $hour])->validate();
        $q = $valid['quiet_hours'];
        OrganizationSettings::put('quiet_hours', json_encode(['on' => (bool) $q['on'], 'from' => $q['from'], 'to' => $q['to']]));
    }

    private function saveSummaryViews(array $data): void
    {
        $valid = validator($data, ['summary_view_defaults' => ['present', 'nullable', 'array']])->validate();
        $views = [];
        foreach ((array) $valid['summary_view_defaults'] as $type => $view) {
            if (! isset(self::TYPE_VIEWS[$type])) {
                throw ValidationException::withMessages(["summary_view_defaults.$type" => [__('Unknown question type.')]]);
            }
            if (! in_array($view, self::TYPE_VIEWS[$type], true)) {
                throw ValidationException::withMessages(["summary_view_defaults.$type" => [__('This question type cannot be shown that way.')]]);
            }
            if ($view !== self::TYPE_VIEWS[$type][0]) { // the built-in default is "no override"
                $views[$type] = $view;
            }
        }
        OrganizationSettings::put('summary_view_defaults', json_encode((object) $views));
    }

    /** One branding field at a time: accent | logo_media_uuid | email_footer_html. */
    private function saveBranding(array $data): void
    {
        $valid = validator($data, ['branding' => ['required', 'array']])->validate();
        $given = $valid['branding'];
        if (count($given) !== 1 || ! in_array(array_key_first($given), self::BRANDING_KEYS, true)) {
            throw ValidationException::withMessages(['branding' => [__('Change one branding field at a time.')]]);
        }
        $field = array_key_first($given);
        $current = array_merge(['accent' => null, 'logo_media_uuid' => null, 'email_footer_html' => ''], (array) SettingsModel::getSetting('branding', []));

        if ($field === 'accent') {
            // a preset key or any #rrggbb; the derived tokens are stored with it, so every client paints the same.
            $accent = validator($given, ['accent' => ['required', 'string', OrganizationSettings::accentRule()]])->validate()['accent'];
            $current = array_merge($current, OrganizationSettings::accentFields($accent));
        } elseif ($field === 'logo_media_uuid') {
            $uuid = validator($given, ['logo_media_uuid' => ['nullable', 'string']])->validate()['logo_media_uuid'];
            if ($uuid !== null && $uuid !== '') {
                // MediaModel is scoped to the current organization: another organization's file is simply not found.
                $media = MediaModel::query()->where('uuid', $uuid)->first();
                if (! $media || ! str_starts_with((string) $media->mime_type, 'image/')) {
                    throw ValidationException::withMessages(['branding.logo_media_uuid' => [__('Pick an image from this organization\'s media.')]]);
                }
            }
            $current['logo_media_uuid'] = $uuid ?: null;
        } else {
            $html = app(HtmlSanitizerService::class)->sanitize((string) ($given['email_footer_html'] ?? ''));
            if (mb_strlen(trim(strip_tags($html))) > 400) {
                throw ValidationException::withMessages(['branding.email_footer_html' => [__('The footer can be at most 400 characters.')]]);
            }
            $current['email_footer_html'] = $html;
        }

        OrganizationSettings::put('branding', json_encode($current));
    }

    /** Members of this organization who have not set up two-step verification yet. */
    private function membersWithoutTwoFactor(): int
    {
        return UsersModel::query()
            ->whereNull('two_factor_confirmed_at')->whereNotNull('password_set_at')
            ->whereNotIn('id', [UsersModel::DEVELOPER, UsersModel::SYSTEM])
            ->whereIn('id', UserLocationsModel::query()->select('user_id')
                ->whereIn('location_id', Organizations::locationIdsIn((int) CurrentOrganization::instance()->id())))
            ->count();
    }

    private function abbreviation(string $timezone): string
    {
        try {
            return (new \DateTimeImmutable('now', new \DateTimeZone($timezone)))->format('T');
        } catch (\Throwable) {
            return $timezone;
        }
    }

    /** Every time zone the server knows, with its offset from UTC now, in the order the server lists them. */
    private function timezones(): array
    {
        $now = new \DateTimeImmutable('now');

        return array_map(fn (string $id) => ['value' => $id, 'offset' => $now->setTimezone(new \DateTimeZone($id))->format('P')], timezone_identifiers_list());
    }
}
