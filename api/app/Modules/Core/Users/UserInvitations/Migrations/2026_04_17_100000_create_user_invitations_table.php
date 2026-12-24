<?php

use App\Platform\Support\Helpers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();
            $table->unsignedBigInteger('user_id');
            $table->string('token_hash', 64)->unique();
            $table->string('ticket_hash', 64)->nullable();
            $table->timestamp('ticket_expires_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('expires_at');
            $table->unsignedBigInteger('created_by_id');
            $table->unsignedBigInteger('updated_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index(['user_id'], 'idx_user_invitations_user_id');
            $table->index(['token_hash'], 'idx_user_invitations_token_hash');
            $table->index(['expires_at'], 'idx_user_invitations_expires_at');
            $table->index(['consumed_at'], 'idx_user_invitations_consumed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_invitations');
    }
};
