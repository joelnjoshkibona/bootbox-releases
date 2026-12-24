<?php

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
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
        Schema::create(RequestTypesModel::TABLE, function (Blueprint $table) {
            $table->id();
            $table->string('name', 255)->unique('request_types_name_unique');
            $table->string('code', 50)->unique('request_types_code_unique');
            $table->text('description')->nullable();
            $table->boolean('requires_approval')->default(true);
            $table->decimal('threshold_amount', 15, 2)->nullable();
            $table->foreignId('status_id')->default('1');

            $table->foreignId('created_by_id');
            $table->foreignId('updated_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->index(['uuid'], 'idx_request_types_uuid');
            $table->index(['created_by_id'], 'idx_request_types_created_by_id');
            $table->index(['updated_by_id'], 'idx_request_types_updated_by_id');
            $table->index(['deleted_at'], 'idx_request_types_deleted_at');

            $table->index(['status_id'], 'idx_request_types_status_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(RequestTypesModel::TABLE);
    }
};
