<?php

use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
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
        Schema::create(RequestTypeStepsModel::TABLE, function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_type_id');
            $table->integer('step_no');
            // Each nullable: empty/null = "any" on that dimension, one id = "specific", several =
            // "some" (OR within the dimension). approver_combinator decides how the non-empty
            // dimensions combine with each other. See 13-request-types/module.md's Decisions.
            $table->json('approver_role_ids')->nullable();
            $table->json('approver_permission_ids')->nullable();
            $table->json('approver_user_ids')->nullable();
            $table->string('approver_combinator', 10)->default('or');
            $table->integer('required_approvals')->default('1');

            $table->foreignId('created_by_id');
            $table->foreignId('updated_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->index(['uuid'], 'idx_request_type_steps_uuid');
            $table->index(['created_by_id'], 'idx_request_type_steps_created_by_id');
            $table->index(['updated_by_id'], 'idx_request_type_steps_updated_by_id');
            $table->index(['deleted_at'], 'idx_request_type_steps_deleted_at');

            $table->index(['request_type_id'], 'idx_request_type_steps_request_type_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(RequestTypeStepsModel::TABLE);
    }
};
