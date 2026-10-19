<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 64);
            $table->date('event_date');
            $table->string('action', 10);
            $table->date('until')->nullable();
            $table->timestamps();
            $table->unique(['plant_id', 'event_key', 'event_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_actions');
    }
};
