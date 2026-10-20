<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Care details for a plant outside the built-in catalogue, estimated by the AI and confirmed by the person who added it.
        // The plant's `species` is the closest catalogue species (its template), so lifecycle, seasons and events keep working.
        Schema::create('plant_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 80);
            $table->string('scientific_name', 100)->nullable();
            $table->string('template', 60);
            $table->unsignedSmallInteger('watering_days');
            $table->string('light', 10);
            $table->string('tip', 240);
            $table->string('confidence', 10)->nullable();
            $table->string('source', 10)->default('ai');
            $table->timestamps();
        });
        Schema::table('plants', function (Blueprint $table) {
            $table->foreignId('profile_id')->nullable()->constrained('plant_profiles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('plants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('profile_id');
        });
        Schema::dropIfExists('plant_profiles');
    }
};
