<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Locations screens: the contact, address, photo and directions the Details tab edits.
 * ERD §01B listed most of them; the table never had them. opening_hours is free text (the
 * prototype edits one line, "Mon–Sat 08:00–20:00"), the photo is a media row. A location's ward is the Wards
 * module's column (its own migration adds it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('address', 255)->nullable()->after('status_id');
            $table->string('district', 255)->nullable()->after('address');
            $table->string('region', 255)->nullable()->after('district');
            $table->foreignId('country_id')->nullable()->after('region');
            $table->string('phone', 50)->nullable()->after('country_id');
            $table->string('email', 255)->nullable()->after('phone');
            $table->decimal('latitude', 10, 7)->nullable()->after('email');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->string('opening_hours', 255)->nullable()->after('longitude');
            $table->text('directions')->nullable()->after('opening_hours');
            $table->foreignId('photo_media_id')->nullable()->after('directions');
            $table->index(['region'], 'idx_locations_region');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropIndex('idx_locations_region');
            $table->dropColumn(['address', 'district', 'region', 'country_id', 'phone', 'email', 'latitude', 'longitude', 'opening_hours', 'directions', 'photo_media_id']);
        });
    }
};
