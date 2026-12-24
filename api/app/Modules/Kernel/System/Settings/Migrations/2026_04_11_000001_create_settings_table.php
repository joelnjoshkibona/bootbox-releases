<?php

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(SettingsModel::TABLE, function (Blueprint $table) {
            // Primary key
            $table->id();

            // Core fields
            $table->string('key', 100)->unique();
            $table->string('group', 50)->default('general');
            $table->string('label', 200);
            $table->text('value')->nullable();
            $table->string('type', 50)->default('string');
            $table->text('options')->nullable();          // JSON — for 'select' type
            $table->text('default_value')->nullable();
            $table->string('validation_rules', 500)->nullable();
            $table->text('description')->nullable();

            // Behavior flags
            $table->boolean('is_public')->default(false);     // Readable without auth
            $table->boolean('is_readonly')->default(false);   // Not editable via UI
            $table->boolean('is_env_backed')->default(false); // Falls back to env(env_key)
            $table->string('env_key', 100)->nullable();       // e.g. MAIL_HOST

            // Display ordering within group
            $table->integer('sort_order')->default(0);

            // Audit fields
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->unsignedBigInteger('updated_by_id')->nullable();

            // Timestamps BEFORE softDeletes
            $table->timestamps();

            // Soft deletes BEFORE UUID
            $table->softDeletes();

            // UUID AFTER timestamps and softDeletes
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            // Indexes — required
            $table->index(['uuid'], 'idx_settings_uuid');
            $table->index(['deleted_at'], 'idx_settings_deleted_at');
            $table->index(['created_by_id'], 'idx_settings_created_by_id');
            $table->index(['updated_by_id'], 'idx_settings_updated_by_id');

            // Business field indexes
            $table->index(['key'], 'idx_settings_key');
            $table->index(['group'], 'idx_settings_group');
            $table->index(['is_public'], 'idx_settings_is_public');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(SettingsModel::TABLE);
    }
};
