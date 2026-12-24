<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * a run's progress while it is made, its file kept privately (never a Media row others can list), and the day
 * that file is deleted. A run finished before this change keeps its file for the default 7 days from its finish.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->unsignedTinyInteger('progress')->nullable()->after('status');
            $table->string('file_path', 500)->nullable()->after('media_id');
            $table->timestamp('expires_at')->nullable()->index()->after('finished_at');
        });

        DB::table('reports')->where('status', 'completed')->whereNull('expires_at')->orderBy('id')->each(function ($row) {
            $from = $row->finished_at ?? $row->updated_at ?? $row->created_at;
            DB::table('reports')->where('id', $row->id)->update(['expires_at' => $from ? Carbon::parse($from)->addDays(7) : now()->addDays(7)]);
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropIndex(['expires_at']);
            $table->dropColumn(['progress', 'file_path', 'expires_at']);
        });
    }
};
