<?php

use App\Modules\Core\Approvals\RequestItems\RequestItemsModel;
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
        Schema::create(RequestItemsModel::TABLE, function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id');
            $table->foreignId('item_id')->nullable();
            $table->string('description', 255)->nullable();
            $table->decimal('quantity', 12, 2)->nullable();
            $table->decimal('amount', 15, 2)->nullable();

            $table->foreignId('created_by_id');
            $table->foreignId('updated_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();

            $table->index(['uuid'], 'idx_request_items_uuid');
            $table->index(['created_by_id'], 'idx_request_items_created_by_id');
            $table->index(['updated_by_id'], 'idx_request_items_updated_by_id');
            $table->index(['deleted_at'], 'idx_request_items_deleted_at');

            $table->index(['item_id'], 'idx_request_items_item_id');
            $table->index(['request_id'], 'idx_request_items_request_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(RequestItemsModel::TABLE);
    }
};
