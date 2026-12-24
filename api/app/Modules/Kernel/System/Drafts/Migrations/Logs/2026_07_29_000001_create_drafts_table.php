<?php

use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->create('drafts', function (Blueprint $table) {
            $table->id();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()));
            // Not an FK — this table lives on the logs connection, cross-DB
            // from the main app's users table, same convention as
            // ActivityLogsModel's user_id (plain indexed column, looked up
            // via a separate cross-connection query, never an Eloquent
            // relation).
            $table->unsignedBigInteger('user_id');
            $table->string('module');
            $table->string('module_group');
            $table->enum('form_type', ['create', 'edit']);
            // Edit: the record's own uuid (already unique — one draft per
            // record). Create: a fixed sentinel ('__new__', never blank),
            // so the unique index below also enforces one active
            // create-draft per user+module rather than silently allowing
            // duplicates (a NULL column can't be relied on for that: two
            // NULLs never compare equal in a unique index).
            $table->string('record_key');
            $table->json('payload');
            // Sliding 14-day window: recomputed to now()+14 days on every
            // save (see DraftsService::save()), not fixed at creation, so a
            // draft actively being worked on across multiple sessions never
            // expires mid-use.
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->unique(['user_id', 'module', 'module_group', 'form_type', 'record_key'], 'drafts_unique_slot');
            $table->index('expires_at');
        });
    }

    public function down()
    {
        Schema::connection('logs_'.env('DB_DRIVER', 'sqlite'))->dropIfExists('drafts');
    }
};
