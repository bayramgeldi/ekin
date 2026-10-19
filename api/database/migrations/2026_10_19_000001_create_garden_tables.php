<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamps();
        });
        Schema::create('spaces', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('kind');
            $t->string('exposure');
            $t->decimal('latitude', 10, 7);
            $t->decimal('longitude', 10, 7);
            $t->string('timezone');
            $t->boolean('indoors')->default(false);
            $t->boolean('drainage')->default(true);
            $t->float('volume_litres')->nullable();
            $t->json('polygon')->nullable();
            $t->timestamps();
        });
        Schema::create('plants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('space_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('species');
            $t->date('planted_at');
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('care_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plant_id')->constrained()->cascadeOnDelete();
            $t->string('kind');
            $t->string('instruction');
            $t->timestamp('due_at');
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['plant_id', 'completed_at', 'due_at']);
        });
    }

    public function down(): void
    {
        foreach (['care_tasks', 'plants', 'spaces', 'api_tokens'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
