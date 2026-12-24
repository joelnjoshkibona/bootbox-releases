<?php

use App\Modules\Core\Approvals\Requests\RequestsModel;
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
        Schema::create(RequestsModel::TABLE, function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique('requests_number_unique');
            $table->foreignId('request_type_id');
            $table->foreignId('requester_id');
            $table->foreignId('location_id')->nullable();
            $table->nullableMorphs('subject');
            $table->decimal('amount', 15, 2)->nullable();
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('draft');
            $table->integer('current_step')->default('0');

            $table->foreignId('created_by_id');
            $table->foreignId('updated_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->index(['uuid'], 'idx_requests_uuid');
            $table->index(['created_by_id'], 'idx_requests_created_by_id');
            $table->index(['updated_by_id'], 'idx_requests_updated_by_id');
            $table->index(['deleted_at'], 'idx_requests_deleted_at');

            $table->index(['location_id'], 'idx_requests_location_id');
            $table->index(['requester_id'], 'idx_requests_requester_id');
            $table->index(['request_type_id'], 'idx_requests_request_type_id');
            $table->index(['status'], 'idx_requests_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(RequestsModel::TABLE);
    }
};
