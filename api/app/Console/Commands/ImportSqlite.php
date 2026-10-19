<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;

class ImportSqlite extends Command
{
    protected $signature = 'ekin:import-sqlite {source : Absolute path to an existing SQLite snapshot}';
    protected $description = 'Copy a SQLite snapshot into an empty PostgreSQL database and verify every record';

    private const TABLES = ['users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'api_tokens', 'spaces', 'plants', 'care_tasks'];

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('The destination must be PostgreSQL.');
            return self::FAILURE;
        }
        $path = realpath($this->argument('source'));
        if (! $path || ! is_file($path)) {
            $this->error('Source snapshot does not exist.');
            return self::FAILURE;
        }
        $source = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $source->exec('PRAGMA query_only=ON');
        $tables = $source->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name != 'migrations'")->fetchAll(PDO::FETCH_COLUMN);
        if (array_diff($tables, self::TABLES) || array_diff(self::TABLES, $tables)) {
            $this->error('Source schema does not match the supported application tables.');
            return self::FAILURE;
        }
        try {
            DB::transaction(function () use ($source) {
                // The API must be stopped during cutover; this also protects
                // against writes from another process while importing.
                DB::statement('LOCK TABLE '.implode(', ', array_map(fn ($t) => '"'.$t.'"', self::TABLES)).' IN ACCESS EXCLUSIVE MODE');
                foreach (self::TABLES as $table) {
                    if (DB::table($table)->exists()) {
                        throw new \RuntimeException('Destination is not empty; refusing to overwrite '.$table.'.');
                    }
                }
                foreach (self::TABLES as $table) {
                    $columns = Schema::getColumns($table);
                    $expected = array_column($columns, 'name');
                    $actual = array_column($source->query('PRAGMA table_info("'.$table.'")')->fetchAll(PDO::FETCH_ASSOC), 'name');
                    $missing = array_values(array_diff($expected, $actual));
                    $nullable = array_column(array_filter($columns, fn ($c) => $c['nullable']), 'name');
                    // Columns added after the legacy snapshot was taken are fine when they are nullable or have a database default.
                    $defaulted = array_column(array_filter($columns, fn ($c) => ! $c['nullable'] && $c['default'] !== null), 'name');
                    if (array_diff($missing, $nullable, $defaulted) || array_diff($actual, $expected)) {
                        throw new \RuntimeException('Column mismatch for '.$table.'.');
                    }
                    $omitted = array_values(array_intersect($missing, $defaulted));
                    $compared = array_values(array_filter($columns, fn ($c) => ! in_array($c['name'], $omitted, true)));
                    $rows = $source->query('SELECT * FROM "'.$table.'"')->fetchAll(PDO::FETCH_ASSOC);
                    $rows = array_map(fn ($row) => $row + array_fill_keys(array_diff($missing, $omitted), null), $rows);
                    foreach (array_chunk($rows, 200) as $chunk) {
                        // PDO string bindings otherwise use PHP's shorter
                        // default float representation and can lose precision.
                        $prepared = array_map(fn ($row) => array_map(fn ($value) => is_float($value) ? sprintf('%.17g', $value) : $value, $row), $chunk);
                        DB::table($table)->insert($prepared);
                    }
                    $copied = DB::table($table)->get()->map(fn ($r) => (array) $r)->all();
                    if (count($rows) !== count($copied) || $this->digest($rows, $compared) !== $this->digest($copied, $compared)) {
                        throw new \RuntimeException('Record verification failed for '.$table.'.');
                    }
                    foreach ($columns as $column) {
                        if (! $column['auto_increment']) { continue; }
                        $name = $column['name'];
                        $sequence = DB::selectOne('SELECT pg_get_serial_sequence(?, ?) AS name', [$table, $name])->name;
                        if ($sequence) {
                            $max = DB::table($table)->max($name);
                            DB::select('SELECT setval(?::regclass, ?, ?)', [$sequence, $max ?? 1, $max !== null]);
                        }
                    }
                    $this->line($table.': '.count($rows).' records verified');
                }
            });
        } catch (\Throwable $e) {
            $this->error('Import rolled back: '.$e->getMessage());
            return self::FAILURE;
        }
        $this->info('Import complete. Source SQLite snapshot was not modified.');
        return self::SUCCESS;
    }

    private function digest(array $rows, array $columns): string
    {
        $normalized = [];
        foreach ($rows as $row) {
            $record = [];
            foreach ($columns as $column) {
                $value = $row[$column['name']];
                $type = $column['type_name'];
                $record[$column['name']] = match (true) {
                    $value === null => null,
                    in_array($type, ['bool', 'boolean']) => (bool) $value,
                    in_array($type, ['int2', 'int4', 'int8', 'integer', 'bigint', 'smallint']) => (string) $value,
                    in_array($type, ['numeric', 'decimal', 'float4', 'float8', 'real', 'double precision']) => sprintf('%.17g', (float) $value),
                    in_array($type, ['json', 'jsonb']) => $this->sortJson(json_decode($value, true, 512, JSON_THROW_ON_ERROR)),
                    default => (string) $value,
                };
            }
            $normalized[] = json_encode($record, JSON_THROW_ON_ERROR);
        }
        // Database text collations may sort the same records differently.
        sort($normalized, SORT_STRING);
        return hash('sha256', implode("\n", $normalized));
    }

    private function sortJson(mixed $value): mixed
    {
        if (is_array($value)) {
            if (! array_is_list($value)) { ksort($value); }
            return array_map(fn ($v) => $this->sortJson($v), $value);
        }
        return $value;
    }
}
