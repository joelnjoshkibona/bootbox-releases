<?php

use App\Modules\Kernel\Users\UserDeviceTokens\UserDeviceTokensModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(UserDeviceTokensModel::TABLE, function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_id');
            $table->text('token')->nullable();
            $table->text('endpoint')->nullable();
            $table->text('p256dh')->nullable();
            $table->text('auth_key')->nullable();
            $table->string('platform', 20);
            $table->string('device_name', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();

            $table->unsignedBigInteger('created_by_id');
            $table->unsignedBigInteger('updated_by_id')->nullable();

            $table->timestamps();
            $table->softDeletes();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->index(['uuid'], 'idx_user_device_tokens_uuid');
            $table->index(['deleted_at'], 'idx_user_device_tokens_deleted_at');
            $table->index(['user_id', 'is_active'], 'idx_user_device_tokens_user_active');
            $table->index(['platform'], 'idx_user_device_tokens_platform');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(UserDeviceTokensModel::TABLE);
    }
};
