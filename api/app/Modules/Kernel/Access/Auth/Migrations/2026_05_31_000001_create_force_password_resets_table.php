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
        Schema::create('force_password_resets', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();
            $table->unsignedBigInteger('user_id');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('expires_at');
            $table->unsignedBigInteger('created_by_id');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id'], 'idx_fpr_user_id');
            $table->index(['token_hash'], 'idx_fpr_token_hash');
            $table->index(['expires_at'], 'idx_fpr_expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('force_password_resets');
    }
};
