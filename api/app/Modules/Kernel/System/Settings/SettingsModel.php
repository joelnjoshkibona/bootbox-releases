<?php

namespace App\Modules\Kernel\System\Settings;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use App\Platform\Support\Languages;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class SettingsModel extends BaseModel
{
    use BelongsToOrganization, HasFactory;

    /** System rows keep organization_id NULL and are shared by every organization. */
    protected static bool $sharesNullOrganizationRows = true;

    public const MODULE = 'Settings';

    public const TABLE = 'settings';

    /** Cache key for the full settings map. */
    public const CACHE_KEY = 'settings';

    /**
     * env() returns null for every key once `config:cache` has run in
     * production -- an env-backed setting whose env_key isn't mapped here
     * only ever resolves while config is NOT cached. Map every env-backed
     * key SettingsSeederData.json actually declares to its real config()
     * path; add a config key + a map entry here for any new env-backed
     * setting.
     */
    public const ENV_CONFIG_MAP = [
        'APP_NAME' => 'app.name',
        'APP_URL' => 'app.url',
        'FRONTEND_URL' => 'app.frontend_url',
        'MAIL_MAILER' => 'mail.default',
        'MAIL_HOST' => 'mail.mailers.smtp.host',
        'MAIL_PORT' => 'mail.mailers.smtp.port',
        'MAIL_FROM_ADDRESS' => 'mail.from.address',
        'MAIL_FROM_NAME' => 'mail.from.name',
        'SESSION_LIFETIME' => 'session.lifetime',
    ];

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'options' => 'array',
        'is_public' => 'boolean',
        'is_readonly' => 'boolean',
        'is_env_backed' => 'boolean',
        'sort_order' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class,
            'created_by_id',
            'id'
        );
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class,
            'updated_by_id',
            'id'
        );
    }

    // ─── Public API ──────────────────────────────────────────────────────────

    protected static function cacheKey(): string
    {
        $organizationId = CurrentOrganization::instance()->id() ?? 'app';

        return self::CACHE_KEY.':'.(int) Cache::get(self::CACHE_KEY.':version', 0).':'.$organizationId;
    }

    /**
     * the settings in force for the current organization: its own rows, plus the app-wide
     * rows it has not overridden. Without a current organization, only the app-wide rows.
     */
    public function scopeEffective($query)
    {
        $organizationId = CurrentOrganization::instance()->id();

        if ($organizationId === null) {
            return $query->whereNull($this->qualifyColumn('organization_id'));
        }

        return $query->whereNot(fn ($q) => $q->whereNull($this->qualifyColumn('organization_id'))
            ->whereIn($this->qualifyColumn('key'), self::withoutGlobalScopes()->select('key')->where('organization_id', $organizationId)));
    }

    /**
     * The row to write when the current organization changes this setting: the organization's own
     * override, created from the app-wide row on first change. App-wide rows change only outside
     * an organization, so one organization can never change another's settings.
     */
    public function rowForCurrentOrganization(): self
    {
        $organizationId = CurrentOrganization::instance()->id();

        if ($organizationId === null || $this->organization_id !== null) {
            return $this;
        }

        return self::withoutGlobalScopes()->firstOrCreate(
            ['organization_id' => $organizationId, 'key' => $this->key],
            collect($this->getAttributes())->except(['id', 'uuid', 'organization_id', 'created_at', 'updated_at', 'deleted_at'])
                ->merge(['created_by_id' => Auth::id() ?? $this->created_by_id])->all()
        );
    }

    /** @return array|null the choices a select offers: the language setting's are the product's languages */
    public function choices(): ?array
    {
        return $this->key === 'language' ? Languages::options() : $this->options;
    }

    /** The rules a value must pass: the language setting's must also be one of the product's languages. */
    public function rules(): ?string
    {
        return $this->key === 'language'
            ? trim(($this->validation_rules ?: 'nullable|string').'|in:'.implode(',', Languages::codes()), '|')
            : $this->validation_rules;
    }

    /**
     * Get a typed setting value by key.
     *
     * Resolution order:
     *   1. DB value (from cache)
     *   2. envFallback(env_key) — config() for mapped keys; only when is_env_backed and DB value is null
     *   3. stored default_value
     *   4. caller-supplied $default
     */
    public static function getSetting(string $key, mixed $default = null): mixed
    {
        $settings = Cache::rememberForever(self::cacheKey(), function () {
            return self::query()->effective()->get()->keyBy('key');
        });

        $setting = $settings->get($key);

        if (! $setting) {
            return $default;
        }

        $value = $setting->value;

        if ($value === null && $setting->is_env_backed && $setting->env_key) {
            $value = self::envFallback($setting->env_key);
        }

        if ($value === null) {
            $value = $setting->default_value;
        }

        if ($value === null) {
            return $default;
        }

        return self::castValue($value, $setting->type);
    }

    /**
     * Invalidate the settings cache.
     * Must be called after any write operation (single edit or bulk group save).
     */
    public static function bustCache(): void
    {
        // Versioned keys: one bust invalidates every organization's cached copy, since an
        // app-wide row is the fallback for all of them.
        Cache::forever(self::CACHE_KEY.':version', (int) Cache::get(self::CACHE_KEY.':version', 0) + 1);
    }

    /**
     * Resolve an env-backed setting's fallback value through config() when
     * the key is mapped (see ENV_CONFIG_MAP's own docblock for why this
     * matters under config:cache), falling back to a raw env() read for an
     * unmapped key — resolves correctly today, but silently returns null
     * the moment config is cached in production.
     */
    public static function envFallback(string $envKey): mixed
    {
        if (isset(self::ENV_CONFIG_MAP[$envKey])) {
            return config(self::ENV_CONFIG_MAP[$envKey]);
        }

        return env($envKey);
    }

    /**
     * Whether this setting has a real stored value, without exposing what
     * it is — the client-facing signal a password-typed setting's `toArray()`
     * override sends instead of the value itself.
     */
    public function hasStoredValue(): bool
    {
        return $this->value !== null && $this->value !== '';
    }

    /**
     * Every read path (list/view/edit responses, activity-history
     * snapshots via HasHistory) serializes through here -- a password-typed
     * setting's stored value must never leave the server, in any of them.
     */
    public function toArray()
    {
        $data = parent::toArray();

        if ($this->type === 'password') {
            $data['has_value'] = $this->hasStoredValue();
            $data['value'] = null;
        }

        return $data;
    }

    /**
     * Cast a raw string value to the appropriate PHP type.
     */
    public static function castValue(mixed $value, string $type): mixed
    {
        return match ($type) {
            'integer' => (int) $value,
            'float' => (float) $value,
            'boolean' => $value === 'true' || $value === '1' || $value === true,
            'json', 'array' => is_array($value) ? $value : json_decode($value, true),
            default => (string) $value,
        };
    }
}
