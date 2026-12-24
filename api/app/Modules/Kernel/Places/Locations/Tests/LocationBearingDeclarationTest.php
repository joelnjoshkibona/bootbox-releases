<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Platform\Models\BaseModel;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A model whose table has a location_id column must SAY SO explicitly —
 * either by declaring `$locationBearing = true` (the scope applies), or by
 * declaring `"location_bearing": false` in its module.json (a deliberate
 * opt-out, e.g. Notifications, whose list is intentionally unscoped).
 * Silence is not an acceptable third state: a new location_id column that
 * nobody declared either way would silently stay unscoped forever, the
 * exact "confirmed live" gap this plan closes for the three tables that
 * already have one.
 *
 * @see BaseModel::$locationBearing
 */
class LocationBearingDeclarationTest extends TestCase
{
    public function test_every_location_id_table_declares_its_bearing_one_way_or_the_other(): void
    {
        $modulesRoot = base_path('app/Modules');
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modulesRoot));

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), 'Model.php')) {
                continue;
            }

            $relative = substr($file->getPathname(), strlen(base_path('app')) + 1);
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $relative);

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new \ReflectionClass($class);
            if ($reflection->isAbstract() || ! $reflection->isSubclassOf(BaseModel::class)) {
                continue;
            }

            /** @var BaseModel $model */
            $model = new $class;

            if (! Schema::connection($model->getConnectionName())->hasColumn($model->getTable(), 'location_id')) {
                continue;
            }

            $moduleJsonPath = dirname($file->getPathname()).'/module.json';
            $declaredFalse = false;
            if (is_file($moduleJsonPath)) {
                $config = json_decode((string) file_get_contents($moduleJsonPath), true);
                $declaredFalse = is_array($config) && array_key_exists('location_bearing', $config) && $config['location_bearing'] === false;
            }

            $this->assertTrue(
                $class::isLocationBearing() || $declaredFalse,
                "{$class}'s table has a location_id column but neither declares \$locationBearing = true "
                    .'nor sets "location_bearing": false in its module.json. Fix: add the flag block to '
                    ."{$class}'s Model file, or add \"location_bearing\": false to {$moduleJsonPath} if this "
                    ."module's rows are deliberately not location-scoped.",
            );
        }
    }
}
