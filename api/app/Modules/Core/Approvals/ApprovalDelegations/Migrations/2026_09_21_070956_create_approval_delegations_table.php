<?php

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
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
        Schema::create(ApprovalDelegationsModel::TABLE, function (Blueprint $table) {
            $table->id();
            $table->foreignId('delegator_user_id');
            $table->foreignId('delegate_user_id');
            $table->foreignId('request_type_id')->nullable();
            $table->date('valid_from');
            $table->date('valid_to');
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('active');

            $table->foreignId('created_by_id');
            $table->foreignId('updated_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->index(['uuid'], 'idx_approval_delegations_uuid');
            $table->index(['created_by_id'], 'idx_approval_delegations_created_by_id');
            $table->index(['updated_by_id'], 'idx_approval_delegations_updated_by_id');
            $table->index(['deleted_at'], 'idx_approval_delegations_deleted_at');

            $table->index(['delegate_user_id'], 'idx_approval_delegations_delegate_user_id');
            $table->index(['delegator_user_id'], 'idx_approval_delegations_delegator_user_id');
            $table->index(['request_type_id'], 'idx_approval_delegations_request_type_id');
            $table->index(['status'], 'idx_approval_delegations_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(ApprovalDelegationsModel::TABLE);
    }
};
