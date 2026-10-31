<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which provider the linked Firebase identity came from ("google.com" or "apple.com"), so the app asks for the right one when
        // confirming an account deletion. Existing identities were all Google.
        Schema::table('users', fn (Blueprint $table) => $table->string('firebase_provider', 20)->nullable());
        DB::table('users')->whereNotNull('firebase_uid')->update(['firebase_provider' => 'google.com']);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('firebase_provider'));
    }
};
