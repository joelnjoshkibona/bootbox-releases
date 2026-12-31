<?php

namespace App\Modules\Kernel\Users\Users;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Logs\Traits\HasHistory;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\UserDeviceTokens\UserDeviceTokensModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Models\Concerns\JournalsActions;
use App\Platform\Support\Languages;
use App\Platform\Support\Search\SearchScopes;
use Closure;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\HasApiTokens;

class UsersModel extends Authenticatable implements HasLocalePreference
{
    /** a model takes only what a service validated; a key that is not a column fails loudly. */
    protected $guarded = [];

    /** Mail and notifications to the user are written in the language they chose, when the product has it. */
    public function preferredLocale(): ?string
    {
        return Languages::has($this->language) ? $this->language : null;
    }

    /**
     * What a user is told when somebody else (or a job) sends it: in the language they chose, else their organization's.
     * The user of this request is told in the request's own.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function inTheirLanguage(?int $userId, Closure $work): mixed
    {
        if ($userId !== null && $userId === Auth::id()) {
            return $work();
        }

        return Languages::in(static::query()->find($userId)?->preferredLocale() ?? Languages::pick((string) SettingsModel::getSetting('language', Languages::main())), $work);
    }

    /** @use HasFactory<UsersFactory> */
    use HasApiTokens, HasFactory, HasHistory, JournalsActions, Notifiable, SoftDeletes;

    public const MODULE = 'Users';

    public const TABLE = 'users';

    protected $table = self::TABLE;

    const SYSTEM = '1';

    const DEVELOPER = '2';

    // When primaryKeyType is "autoincrement"
    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            // TOTP secret and recovery codes (a list of xxxx-xxxx strings) are stored encrypted.
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'open_last_organization' => 'boolean',
        ];
    }

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return UsersFactory::new();
    }

    public function creator(): BelongsTo
    {
        return $this->BelongsTo(
            UsersModel::class, 'created_by_id', 'id'
        );
    }

    public function updater(): BelongsTo
    {
        return $this->BelongsTo(
            UsersModel::class, 'updated_by_id', 'id'
        );
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(
            StatusesModel::class,
            'status_id',
            'id',
        );
    }

    /** the TOTP second step is on once the authenticator has been confirmed. */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /**
     * Get all locations assigned to this user
     * Many-to-many relationship through user_locations table
     */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(
            LocationsModel::class,
            'user_locations',
            'user_id',
            'location_id'
        );
    }

    /**
     * Get user-location assignment records (pivot table records)
     * This gives us access to is_primary flag
     */
    public function userLocations(): HasMany
    {
        return $this->hasMany(
            UserLocationsModel::class,
            'user_id',
            'id'
        );
    }

    /**
     * Get device tokens for push notifications
     */
    public function deviceTokens(): HasMany
    {
        return $this->hasMany(
            UserDeviceTokensModel::class,
            'user_id',
            'id'
        );
    }

    /**
     * Get primary location for this user
     * Only one location per user can be marked as primary
     */
    public function primaryLocation(): HasOne
    {
        return $this->hasOne(
            UserLocationsModel::class,
            'user_id',
            'id'
        )->where('is_primary', true);
    }

    /**
     * Get default location (primary or first assigned)
     */
    public function getDefaultLocation()
    {
        $primary = $this->primaryLocation;
        if ($primary) {
            return $primary->location;
        }

        return $this->locations()->first();
    }

    /**
     * users are shared across organizations, so every list, select and view of them is narrowed to
     * users assigned inside the current organization, within the viewer's locations (the developer
     * and system accounts are never listed). SelectController applies this to its queries.
     */
    public static function applyRecordScope(Builder $query): Builder
    {
        return SearchScopes::users($query);
    }
}
