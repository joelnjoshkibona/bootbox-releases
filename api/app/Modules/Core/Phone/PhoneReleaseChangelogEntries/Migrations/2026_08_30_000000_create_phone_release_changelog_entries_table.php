<?php

/**
 * Child of phone_releases (phone_release_id, required). Managed inline
 * from PhoneReleases' own create/edit form via the `inline_items` config
 * (see module.json's `inline_items` entry) -- scaffolded as its own module
 * directory (Model + Migration only, no Controller/Routes/Services) since
 * the parent's Create/Edit services instantiate this Eloquent model
 * directly and need it to exist. No independent lifecycle: rows are
 * always cascade-deleted with the parent release.
 *
 * Depends on: phone_releases (phone_release_id). Must already exist --
 * run this migration AFTER create_phone_releases_table.
 */

use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phone_release_changelog_entries', function (Blueprint $table) {
            $table->id();

            $table->foreignId('phone_release_id');
            $table->enum('type', ['NEW', 'IMPROVED', 'FIXED', 'SECURITY', 'ISSUE']);
            $table->text('description');

            $table->unsignedBigInteger('created_by_id');
            $table->unsignedBigInteger('updated_by_id')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->index(['uuid'], 'idx_phone_release_changelog_entries_uuid');
            $table->index(['deleted_at'], 'idx_phone_release_changelog_entries_deleted_at');
            $table->index(['created_by_id'], 'idx_phone_release_changelog_entries_created_by_id');
            $table->index(['updated_by_id'], 'idx_phone_release_changelog_entries_updated_by_id');
            $table->index(['phone_release_id'], 'idx_phone_release_changelog_entries_phone_release_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_release_changelog_entries');
    }
};
