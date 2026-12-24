<?php

use App\Modules\Kernel\System\WorkflowStatuses\WorkflowRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** the task workflow's statuses, one copy per organization (the defaults are in module.json). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_statuses', fn (Blueprint $table) => WorkflowRegistry::columns($table));
    }

    public function down(): void
    {
        Schema::dropIfExists('task_statuses');
    }
};
