<?php

use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create(MenusModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Tree: plain adjacency-list (parent_id + position), not a
            // closure table (see LocationClosures) -- menus are a shallow,
            // infrequently-changed, admin-edited tree with simple
            // "give me the whole tree" query needs, not deep hierarchical
            // ancestor/descendant lookups. A closure table would be
            // over-engineering here.
            $table->unsignedBigInteger('parent_id')->nullable();

            // Business fields
            $table->string('title', 255);
            $table->string('url', 255)->nullable();
            $table->string('icon', 255)->nullable();
            // A single permission string OR a JSON array of permission
            // strings (any-of); null means always visible to any
            // authenticated user. Mirrors FRONTEND/src/menus.json's own
            // existing shape exactly, just column-backed instead of file-backed.
            $table->json('permission')->nullable();
            // Set only for generator-managed entries -- make:module upserts
            // a menu row by THIS key, not by title/url. This is the actual
            // fix for a real idempotency bug the old JSON-file approach had:
            // re-running make:module --force after an entry was manually
            // relocated (a different URL than the generator's own default)
            // wasn't recognized as already existing and added a duplicate.
            $table->string('module_route', 255)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);

            // Audit fields
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->unsignedBigInteger('updated_by_id')->nullable();

            // Timestamps BEFORE softDeletes
            $table->timestamps();

            // Soft deletes BEFORE UUID
            $table->softDeletes();

            // UUID AFTER timestamps and softDeletes
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            // Indexes
            $table->index(['uuid'], 'idx_menus_uuid');
            $table->index(['deleted_at'], 'idx_menus_deleted_at');
            $table->index(['created_by_id'], 'idx_menus_created_by_id');
            $table->index(['updated_by_id'], 'idx_menus_updated_by_id');
            $table->index(['parent_id'], 'idx_menus_parent_id');
            $table->index(['module_route'], 'idx_menus_module_route');
            $table->index(['parent_id', 'position'], 'idx_menus_parent_position');

            $table->foreign('parent_id', 'fk_menus_parent_id')
                ->references('id')->on(MenusModel::TABLE)
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(MenusModel::TABLE);
    }
};
