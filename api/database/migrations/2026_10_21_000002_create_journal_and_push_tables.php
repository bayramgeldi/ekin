<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 12);
            $table->text('body');
            $table->date('entry_date');
            $table->timestamps();
            $table->index(['plant_id', 'entry_date']);
        });
        Schema::create('push_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 200)->unique();
            $table->string('platform', 10)->nullable();
            $table->timestamps();
        });
        // Remembers which reminders were already pushed so a retry or a second scheduler run never sends them twice.
        Schema::create('event_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plant_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 64);
            $table->date('event_date');
            $table->timestamp('sent_at');
            $table->unique(['user_id', 'plant_id', 'event_key', 'event_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_notifications');
        Schema::dropIfExists('push_tokens');
        Schema::dropIfExists('journal_entries');
    }
};
