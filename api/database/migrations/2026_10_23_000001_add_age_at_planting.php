<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Trees are often planted as saplings that are already a few years old, or were planted so long ago that only their
    // approximate age is known. This is the plant's age in whole years on its planting date.
    public function up(): void
    {
        Schema::table('plants', function (Blueprint $table) {
            $table->unsignedSmallInteger('age_at_planting')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('plants', function (Blueprint $table) {
            $table->dropColumn('age_at_planting');
        });
    }
};
