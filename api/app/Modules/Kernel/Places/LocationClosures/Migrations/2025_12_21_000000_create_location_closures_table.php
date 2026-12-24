<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Closure table for hierarchical location structures (Nested Set Model).
     * Stores ancestor-descendant relationships for efficient hierarchy queries.
     */
    public function up(): void
    {
        Schema::create('location_closures', function (Blueprint $table) {
            // Composite primary key for the hierarchy
            $table->unsignedBigInteger('ancestor_id');
            $table->unsignedBigInteger('descendant_id');
            $table->unsignedInteger('depth')->comment('Depth in hierarchy (0 = same node)');

            // Composite primary key
            $table->primary(['ancestor_id', 'descendant_id']);

            // Indexes for hierarchy queries
            $table->index(['ancestor_id'], 'idx_location_closures_ancestor_id');
            $table->index(['descendant_id'], 'idx_location_closures_descendant_id');
            $table->index(['descendant_id', 'depth'], 'idx_location_closures_descendant_depth');
            $table->index(['ancestor_id', 'depth'], 'idx_location_closures_ancestor_depth');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('location_closures');
    }
};
