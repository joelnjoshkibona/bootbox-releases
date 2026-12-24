<?php

use App\Modules\Core\Approvals\RequestApprovals\RequestApprovalsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create(RequestApprovalsModel::TABLE, function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id');
            $table->integer('step_no');
            $table->foreignId('approver_user_id');
            $table->foreignId('acted_by_user_id')->nullable();
            $table->foreignId('approval_delegation_id')->nullable();
            $table->string('decision', 20)->default('pending');
            $table->text('comment')->nullable();
            $table->datetime('acted_at')->nullable();

            $table->foreignId('created_by_id');
            $table->foreignId('updated_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->index(['uuid'], 'idx_request_approvals_uuid');
            $table->index(['created_by_id'], 'idx_request_approvals_created_by_id');
            $table->index(['updated_by_id'], 'idx_request_approvals_updated_by_id');
            $table->index(['deleted_at'], 'idx_request_approvals_deleted_at');

            $table->index(['acted_by_user_id'], 'idx_request_approvals_acted_by_user_id');
            $table->index(['approval_delegation_id'], 'idx_request_approvals_approval_delegation_id');
            $table->index(['approver_user_id'], 'idx_request_approvals_approver_user_id');
            $table->index(['decision'], 'idx_request_approvals_decision');
            $table->index(['request_id'], 'idx_request_approvals_request_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(RequestApprovalsModel::TABLE);
    }
};
