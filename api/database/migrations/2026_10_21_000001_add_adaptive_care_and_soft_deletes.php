<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plants', function (Blueprint $table) {
            // Days added to (or taken from) the species interval, learned from the user's soil observations.
            $table->tinyInteger('interval_adjust')->default(0);
            $table->softDeletes();
        });
        Schema::table('spaces', function (Blueprint $table) {
            $table->softDeletes();
        });
        Schema::table('care_tasks', function (Blueprint $table) {
            $table->string('observation', 10)->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('notified_at')->nullable();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('weekly_digest')->default(true);
            $table->boolean('planting_reminders')->default(false);
            $table->timestamp('digest_sent_at')->nullable();
            $table->string('planting_sent_month', 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['weekly_digest', 'planting_reminders', 'digest_sent_at', 'planting_sent_month']);
        });
        Schema::table('care_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('completed_by');
            $table->dropColumn(['observation', 'notified_at']);
        });
        Schema::table('spaces', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('plants', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn('interval_adjust');
        });
    }
};
