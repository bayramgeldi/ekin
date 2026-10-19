<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PostgresImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_preserves_records_and_sequences_and_refuses_overwrite(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Run with EKIN_TEST_POSTGRES=1 against postgres-test.');
        }
        $path = tempnam(sys_get_temp_dir(), 'ekin-import-');
        config(['database.connections.import_source' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '', 'foreign_key_constraints' => true]]);
        try {
            Artisan::call('migrate', ['--database' => 'import_source', '--force' => true]);
            \Illuminate\Support\Facades\Schema::connection('import_source')->table('users', function (\Illuminate\Database\Schema\Blueprint $table) {
                $table->dropUnique(['firebase_uid']);
                $table->dropColumn('firebase_uid');
            });
            // Rebuild the legacy source: later additions did not exist in the original SQLite database.
            \Illuminate\Support\Facades\Schema::connection('import_source')->dropIfExists('event_actions');
            \Illuminate\Support\Facades\Schema::connection('import_source')->table('users', fn (\Illuminate\Database\Schema\Blueprint $table) => $table->dropColumn('reminder_hour'));
            $source = DB::connection('import_source');
            $password = Hash::make('migration-test-password');
            $source->table('users')->insert(['id' => 42, 'name' => 'Importer test', 'email' => 'import@example.com', 'password' => $password]);
            $source->table('spaces')->insert(['id' => 51, 'user_id' => 42, 'name' => 'Plot', 'kind' => 'plot', 'exposure' => 'sun', 'latitude' => 41.123456789012, 'longitude' => 29.123456789012, 'timezone' => 'Europe/Istanbul', 'indoors' => 0, 'drainage' => 1, 'polygon' => '[[41,29],[41.01,29],[41,29.01]]']);
            $source->table('plants')->insert(['id' => 91, 'space_id' => 51, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => '2026-10-19']);
            $source->statement('UPDATE spaces SET latitude = 41.123456789012345 WHERE id = 51');
            $source->table('care_tasks')->insert(['id' => 123, 'plant_id' => 91, 'kind' => 'moisture_check', 'instruction' => 'Check soil', 'due_at' => '2026-10-21 12:00:00']);
            $source->table('api_tokens')->insert(['id' => 17, 'user_id' => 42, 'hash' => hash('sha256', 'keep-existing-token'), 'expires_at' => '2099-01-01 00:00:00']);
            $source->disconnect();
            $this->artisan('ekin:import-sqlite', ['source' => $path])->assertSuccessful();
            $this->assertDatabaseHas('users', ['id' => 42, 'password' => $password]);
            $this->assertDatabaseHas('care_tasks', ['id' => 123, 'plant_id' => 91]);
            $this->assertDatabaseHas('api_tokens', ['hash' => hash('sha256', 'keep-existing-token')]);
            $space = \App\Models\Space::findOrFail(51);
            $this->assertFalse($space->indoors); $this->assertTrue($space->drainage);
            $this->assertSame(41.123456789012345, $space->latitude);
            $this->assertCount(3, $space->polygon);
            $this->assertGreaterThan(42, DB::table('users')->insertGetId(['name' => 'Next', 'email' => 'next@example.com', 'password' => $password]));
            $this->artisan('ekin:import-sqlite', ['source' => $path])->assertFailed();
            $this->assertDatabaseCount('users', 2);
            $this->assertSame(1, $source->table('users')->count());
        } finally {
            DB::purge('import_source');
            if (is_file($path)) { unlink($path); }
        }
    }
}
