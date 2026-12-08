<?php

namespace App\Services\Legacy;

use Generator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Throwable;

/** Read-only access to the legacy database. Rows are read by column position (see LegacySchema). */
class LegacySource
{
    /** @var array<string, string> table => problem */
    public array $tableProblems = [];

    public function __construct(private string $connection = 'legacy') {}

    public function connection(): ConnectionInterface
    {
        return DB::connection($this->connection);
    }

    /** Can we reach the legacy database? Returns null when fine, otherwise the reason. */
    public function check(): ?string
    {
        if ($this->connection === 'legacy' && config('database.connections.legacy.database') === '' && ! config('database.connections.legacy.url')) {
            return 'The legacy database is not set up. Add LEGACY_DB_DATABASE, LEGACY_DB_USERNAME and LEGACY_DB_PASSWORD to the .env file.';
        }
        try {
            $this->connection()->getPdo();

            return $this->hasTable('registerapplicant') || $this->hasTable('company') ? null : 'Connected, but this does not look like the Data At Ease database (no company or registerapplicant table).';
        } catch (Throwable $e) {
            return 'Cannot connect to the legacy database: '.$e->getMessage();
        }
    }

    public function hasTable(string $table): bool
    {
        try {
            return Schema::connection($this->connection)->hasTable($table);
        } catch (Throwable) {
            return false;
        }
    }

    public function count(string $table): ?int
    {
        return $this->hasTable($table) ? (int) $this->connection()->table($table)->count() : null;
    }

    /**
     * Rows of a table as arrays keyed by our column names, oldest first.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function rows(string $table): Generator
    {
        $columns = LegacySchema::columns($table);
        if (! $this->hasTable($table)) {
            return;
        }
        $actual = Schema::connection($this->connection)->getColumnListing($table);
        if (count($actual) < count($columns)) {
            $this->tableProblems[$table] = 'has '.count($actual).' columns, expected '.count($columns).': not imported';

            return;
        }
        if (count($actual) > count($columns)) {
            $this->tableProblems[$table] = 'has '.count($actual).' columns, expected '.count($columns).': extra columns ignored';
        }

        $pdo = $this->connection()->getPdo();
        $quote = $this->connection()->getDriverName() === 'mysql' ? '`' : '"';
        $statement = $pdo->prepare('select * from '.$quote.$table.$quote.' order by 1');
        $statement->execute();
        while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
            yield array_combine($columns, array_map(fn ($v) => is_string($v) ? trim($v) : $v, array_slice($row, 0, count($columns))));
        }
    }

    /** All rows of a table in memory, keyed by id. */
    public function all(string $table): array
    {
        $rows = [];
        foreach ($this->rows($table) as $row) {
            $rows[(string) $row['id']] = $row;
        }

        return $rows;
    }
}
