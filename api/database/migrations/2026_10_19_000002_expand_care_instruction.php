<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('care_tasks', function (Blueprint $table) {
            $table->text('instruction')->change();
        });
    }

    public function down(): void
    {
        if (DB::table('care_tasks')->whereRaw('length(instruction) > 255')->exists()) {
            throw new RuntimeException('Refusing to shrink care instructions because existing text would be truncated.');
        }
        Schema::table('care_tasks', function (Blueprint $table) {
            $table->string('instruction')->change();
        });
    }
};
