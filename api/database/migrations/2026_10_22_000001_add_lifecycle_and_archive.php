<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plants', function (Blueprint $table) {
            // An archived plant keeps its whole history but leaves the garden, reminders and care schedule.
            $table->timestamp('archived_at')->nullable()->index();
            $table->string('archive_reason', 12)->nullable();
            $table->text('archive_note')->nullable();
        });
        Schema::table('journal_entries', function (Blueprint $table) {
            // A stage the user saw the plant reach (re-anchors the lifecycle timeline), or a measured value such as height in cm.
            $table->string('milestone', 20)->nullable();
            $table->double('value')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropColumn(['milestone', 'value']);
        });
        Schema::table('plants', function (Blueprint $table) {
            $table->dropIndex(['archived_at']);
            $table->dropColumn(['archived_at', 'archive_reason', 'archive_note']);
        });
    }
};
