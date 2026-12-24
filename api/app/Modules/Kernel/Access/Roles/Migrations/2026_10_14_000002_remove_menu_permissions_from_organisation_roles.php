<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menu Management is a platform tool. No organization role (system or custom) keeps a Menus.*
 * permission; only the developer role (id 1) does.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->where('id', '!=', 1)->whereNotNull('permissions')->orderBy('id')->each(function ($role) {
            $list = json_decode($role->permissions, true);
            if (! is_array($list)) {
                return;
            }
            $kept = array_values(array_filter($list, fn ($name) => ! (is_string($name) && str_starts_with($name, 'Menus.'))));
            if ($kept !== $list) {
                DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($kept)]);
            }
        });
    }

    public function down(): void
    {
        // Removed grants are not restored.
    }
};
