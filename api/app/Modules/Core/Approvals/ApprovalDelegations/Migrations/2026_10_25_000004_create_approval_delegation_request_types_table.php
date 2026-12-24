<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A delegation covers several request types (none = every type), so the single request_type_id becomes a pivot.
 * Existing rows keep their one type.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_delegation_request_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_delegation_id');
            $table->foreignId('request_type_id');
            $table->unique(['approval_delegation_id', 'request_type_id'], 'approval_delegation_request_types_unique');
            $table->index(['request_type_id'], 'idx_approval_delegation_request_types_type');
        });

        foreach (DB::table('approval_delegations')->whereNotNull('request_type_id')->get(['id', 'request_type_id']) as $row) {
            DB::table('approval_delegation_request_types')->insert(['approval_delegation_id' => $row->id, 'request_type_id' => $row->request_type_id]);
        }

        Schema::table('approval_delegations', function (Blueprint $table) {
            $table->dropIndex('idx_approval_delegations_request_type_id');
        });
        Schema::table('approval_delegations', function (Blueprint $table) {
            $table->dropColumn('request_type_id');
        });
    }

    public function down(): void
    {
        Schema::table('approval_delegations', function (Blueprint $table) {
            $table->foreignId('request_type_id')->nullable()->after('delegate_user_id');
            $table->index(['request_type_id'], 'idx_approval_delegations_request_type_id');
        });
        foreach (DB::table('approval_delegation_request_types')->orderBy('id')->get() as $row) {
            DB::table('approval_delegations')->where('id', $row->approval_delegation_id)->whereNull('request_type_id')->update(['request_type_id' => $row->request_type_id]);
        }
        Schema::dropIfExists('approval_delegation_request_types');
    }
};
