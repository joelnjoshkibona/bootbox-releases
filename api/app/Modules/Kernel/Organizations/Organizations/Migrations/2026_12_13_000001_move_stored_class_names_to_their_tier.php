<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modules moved to their tier (Kernel is sign-in, access, the organization and what every module uses; Core is a
 * feature a product has or leaves out), so their classes changed names. As in the folder rename before it: every
 * column whose name ends in _type, in every table, has each value under a moved module's old name renamed.
 */
return new class extends Migration
{
    public const MOVED = [
        'App\\Modules\\Core\\Access\\Permissions\\' => 'App\\Modules\\Kernel\\Access\\Permissions\\',
        'App\\Modules\\Core\\Access\\Roles\\' => 'App\\Modules\\Kernel\\Access\\Roles\\',
        'App\\Modules\\Core\\Content\\Help\\' => 'App\\Modules\\Kernel\\Content\\Help\\',
        'App\\Modules\\Core\\Content\\Media\\' => 'App\\Modules\\Kernel\\Content\\Media\\',
        'App\\Modules\\Core\\Content\\Menus\\' => 'App\\Modules\\Kernel\\Content\\Menus\\',
        'App\\Modules\\Core\\Content\\Statuses\\' => 'App\\Modules\\Kernel\\Content\\Statuses\\',
        'App\\Modules\\Core\\Messages\\Notifications\\' => 'App\\Modules\\Kernel\\Messages\\Notifications\\',
        'App\\Modules\\Core\\Messages\\NotificationActions\\' => 'App\\Modules\\Kernel\\Messages\\NotificationActions\\',
        'App\\Modules\\Core\\Messages\\NotificationMappings\\' => 'App\\Modules\\Kernel\\Messages\\NotificationMappings\\',
        'App\\Modules\\Core\\Messages\\NotificationSubscriptions\\' => 'App\\Modules\\Kernel\\Messages\\NotificationSubscriptions\\',
        'App\\Modules\\Core\\Places\\Countries\\' => 'App\\Modules\\Kernel\\Places\\Countries\\',
        'App\\Modules\\Core\\Places\\LocationClosures\\' => 'App\\Modules\\Kernel\\Places\\LocationClosures\\',
        'App\\Modules\\Core\\Places\\LocationTypes\\' => 'App\\Modules\\Kernel\\Places\\LocationTypes\\',
        'App\\Modules\\Core\\Places\\Locations\\' => 'App\\Modules\\Kernel\\Places\\Locations\\',
        'App\\Modules\\Core\\Users\\Users\\' => 'App\\Modules\\Kernel\\Users\\Users\\',
        'App\\Modules\\Core\\Users\\UserLocations\\' => 'App\\Modules\\Kernel\\Users\\UserLocations\\',
        'App\\Modules\\Core\\Users\\UserDeviceTokens\\' => 'App\\Modules\\Kernel\\Users\\UserDeviceTokens\\',
        'App\\Modules\\Kernel\\Access\\ActingAs\\' => 'App\\Modules\\Core\\Approvals\\ActingAs\\',
        'App\\Modules\\Kernel\\Access\\ApiKeys\\' => 'App\\Modules\\Core\\Access\\ApiKeys\\',
        'App\\Modules\\Kernel\\Access\\ViewAs\\' => 'App\\Modules\\Core\\Access\\ViewAs\\',
        'App\\Modules\\Kernel\\System\\Sync\\' => 'App\\Modules\\Core\\Offline\\Sync\\',
    ];

    public function up(): void
    {
        $this->rename(self::MOVED);
    }

    public function down(): void
    {
        $this->rename(array_flip(self::MOVED));
    }

    /** @param  array<string, string>  $prefixes  old prefix => new prefix */
    private function rename(array $prefixes): void
    {
        foreach (Schema::getTables() as $table) {
            $name = $table['name'];
            foreach (Schema::getColumns($name) as $column) {
                if (! str_ends_with($column['name'], '_type')) {
                    continue;
                }
                $col = $column['name'];
                foreach (DB::table($name)->whereNotNull($col)->distinct()->pluck($col) as $value) {
                    foreach ($prefixes as $old => $new) {
                        if (is_string($value) && str_starts_with($value, $old)) {
                            DB::table($name)->where($col, $value)->update([$col => $new.substr($value, strlen($old))]);
                            break;
                        }
                    }
                }
            }
        }
    }
};
