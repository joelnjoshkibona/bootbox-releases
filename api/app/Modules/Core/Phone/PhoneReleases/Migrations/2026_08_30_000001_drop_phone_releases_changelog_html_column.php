<?php

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Superseded by phone_release_changelog_entries (structured NEW/IMPROVED/
// FIXED/SECURITY/ISSUE rows, one release-to-many) -- a single free-form
// HTML blob can't be validated per-entry or rendered with consistent
// per-type badges. No production releases carried real changelog_html
// content at the time of this migration (table was emptied first), so
// there is nothing to backfill.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(PhoneReleasesModel::TABLE, function (Blueprint $table) {
            $table->dropColumn('changelog_html');
        });
    }

    public function down(): void
    {
        Schema::table(PhoneReleasesModel::TABLE, function (Blueprint $table) {
            $table->text('changelog_html')->nullable();
        });
    }
};
