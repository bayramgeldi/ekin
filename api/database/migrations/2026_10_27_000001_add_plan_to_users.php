<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The subscription a person has: "free" (a small monthly AI allowance) or "pro" (a larger one), optionally ending at a date.
        Schema::table('users', function (Blueprint $table) {
            $table->string('plan', 10)->default('free');
            $table->timestamp('plan_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['plan', 'plan_expires_at']));
    }
};
