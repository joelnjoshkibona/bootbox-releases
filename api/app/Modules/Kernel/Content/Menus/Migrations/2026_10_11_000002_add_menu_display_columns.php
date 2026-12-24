<?php

use App\Modules\Kernel\Content\Menus\MenusModel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menu display columns (sidebar modes): the heading inside a panel, how a parent opens, and its animation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(MenusModel::TABLE, function (Blueprint $table) {
            $table->string('group_label', 80)->nullable()->after('icon');
            $table->enum('display_mode', ['dropdown', 'panel', 'section'])->nullable()->after('group_label');
            $table->enum('animation', ['default', 'stagger', 'fade', 'slide', 'none'])->default('default')->after('display_mode');
        });
    }

    public function down(): void
    {
        Schema::table(MenusModel::TABLE, function (Blueprint $table) {
            $table->dropColumn(['group_label', 'display_mode', 'animation']);
        });
    }
};
