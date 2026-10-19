<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite did not enforce the old DECIMAL(10,7) declaration. Preserve
        // those existing floating-point coordinates when moving to PostgreSQL.
        Schema::table('spaces', function (Blueprint $table) {
            $table->double('latitude')->change();
            $table->double('longitude')->change();
        });
    }

    public function down(): void
    {
        foreach (DB::table('spaces')->select(['latitude', 'longitude'])->cursor() as $space) {
            foreach (['latitude', 'longitude'] as $field) {
                if ((float) $space->$field !== round((float) $space->$field, 7)) {
                    throw new RuntimeException('Refusing to reduce stored coordinate precision.');
                }
            }
        }
        Schema::table('spaces', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->change();
            $table->decimal('longitude', 10, 7)->change();
        });
    }
};
