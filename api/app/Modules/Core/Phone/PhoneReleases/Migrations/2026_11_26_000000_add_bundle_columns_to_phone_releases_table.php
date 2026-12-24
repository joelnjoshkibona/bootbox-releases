<?php

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Bundle updates: a release's OTA file is its newest bundle (the app's own files for this release's version code).
// ota_number counts them from 1 (0: no bundle has been published; an OTA file with number 0 is not offered as one);
// ota_notes is what changed in the newest. A withdrawn bundle keeps its number with no file: phones on it go back.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(PhoneReleasesModel::TABLE, function (Blueprint $table) {
            $table->unsignedInteger('ota_number')->default(0)->after('ota_media_id');
            $table->json('ota_notes')->nullable()->after('ota_number');
        });
    }

    public function down(): void
    {
        Schema::table(PhoneReleasesModel::TABLE, function (Blueprint $table) {
            $table->dropColumn(['ota_number', 'ota_notes']);
        });
    }
};
