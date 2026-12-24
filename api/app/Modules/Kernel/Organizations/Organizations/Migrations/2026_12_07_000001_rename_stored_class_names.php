<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Core's People folder became Users and Kernel's Tenancy folder became Organizations (the kit's words), so their glossary: allow (the old folder names)
 * classes changed names. A polymorphic column stores a class name (a sign-in token's tokenable_type, a notification's
 * notifiable_type, media's model_type…): every column whose name ends in _type, in every table, is read here, so a
 * table added later is not missed. Each stored value under an old name gets the new one; values are matched in PHP,
 * not with LIKE, so a backslash means the same on every database.
 */
return new class extends Migration
{
    public const RENAMED = [
        'App\\Modules\\Core\\People\\' => 'App\\Modules\\Core\\Users\\',  // glossary: allow (the old name, renamed here)
        'App\\Modules\\Kernel\\Tenancy\\' => 'App\\Modules\\Kernel\\Organizations\\',  // glossary: allow (the old name, renamed here)
    ];

    public function up(): void
    {
        $this->rename(self::RENAMED);
    }

    public function down(): void
    {
        $this->rename(array_flip(self::RENAMED));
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
