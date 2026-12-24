<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** a step has a name ("The owner") and may override the workflow's channels, marking them required. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_type_steps', function (Blueprint $table) {
            $table->string('name', 120)->nullable()->after('step_no');
            $table->json('notify_channels')->nullable()->after('required_approvals');
            $table->boolean('notify_required')->default(false)->after('notify_channels');
        });
    }

    public function down(): void
    {
        Schema::table('request_type_steps', function (Blueprint $table) {
            $table->dropColumn(['name', 'notify_channels', 'notify_required']);
        });
    }
};
