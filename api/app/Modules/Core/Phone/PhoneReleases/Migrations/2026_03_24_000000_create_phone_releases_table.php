<?php

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(PhoneReleasesModel::TABLE, function (Blueprint $table) {
            $table->id();

            $table->string('version', 50);
            $table->unsignedInteger('version_code');
            $table->text('changelog')->nullable();

            // Media references (indexed, no hard FK constraints)
            $table->unsignedBigInteger('apk_media_id');
            $table->unsignedBigInteger('ota_media_id')->nullable();

            $table->boolean('is_active')->default(true);
            $table->boolean('is_mandatory')->default(false);

            $table->unsignedBigInteger('created_by_id');
            $table->unsignedBigInteger('updated_by_id')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->index(['uuid'], 'idx_phone_releases_uuid');
            $table->index(['deleted_at'], 'idx_phone_releases_deleted_at');
            $table->index(['created_by_id'], 'idx_phone_releases_created_by_id');
            $table->unique(['version'], 'uq_phone_releases_version');
            $table->unique(['version_code'], 'uq_phone_releases_version_code');
            $table->index(['is_active'], 'idx_phone_releases_is_active');
            $table->index(['is_mandatory'], 'idx_phone_releases_is_mandatory');
            $table->index(['apk_media_id'], 'idx_phone_releases_apk_media_id');
            $table->index(['ota_media_id'], 'idx_phone_releases_ota_media_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(PhoneReleasesModel::TABLE);
    }
};
