<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Shared plant icons, drawn once by the AI and sanitised: one per catalogue species, and one per AI-estimated plant name.
        Schema::create('plant_icons', function (Blueprint $table) {
            $table->id();
            $table->string('key', 70)->unique();
            $table->string('label', 80);
            $table->text('svg');
            $table->string('model', 60)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plant_icons');
    }
};
