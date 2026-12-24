<?php

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// SanitizeInputMiddleware only preserves HTML tags on fields whose name
// ends with "_html" -- changelog didn't follow that convention, so its
// real markup was being silently stripped on every save.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(PhoneReleasesModel::TABLE, function (Blueprint $table) {
            $table->renameColumn('changelog', 'changelog_html');
        });
    }

    public function down(): void
    {
        Schema::table(PhoneReleasesModel::TABLE, function (Blueprint $table) {
            $table->renameColumn('changelog_html', 'changelog');
        });
    }
};
