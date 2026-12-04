<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database\Migrations;

use Laravel\Brainfuck\Database\Connection;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Database\Schema\Builder;

final class Migrator
{
    private const REPOSITORY_TABLE = 'migrations';

    public function __construct(
        private readonly Connection $connection,
        private readonly string $path,
    ) {
    }

    /**
     * @return list<string>
     */
    public function migrate(): array
    {
        $this->ensureRepository();

        $files = $this->migrationFiles();
        $ran = $this->ranMigrations();
        $batch = $this->nextBatch();
        $schemaName = $this->connection->quote(self::REPOSITORY_TABLE);
        $migrationColumn = $this->connection->quote('migration');
        $batchColumn = $this->connection->quote('batch');

        $done = [];

        foreach ($files as $file) {
            $name = $this->migrationName($file);
            if (isset($ran[$name])) {
                continue;
            }

            $migration = $this->loadMigration($file);

            $this->connection->transaction(
                function (Connection $connection) use ($migration, $name, $batch, $schemaName, $migrationColumn, $batchColumn): void {
                    $schema = new Builder($connection);

                    $this->invokeMigration($migration, 'up', $schema);

                    $connection->statement(
                        sprintf('insert into %s (%s, %s) values (?, ?)', $schemaName, $migrationColumn, $batchColumn),
                        [$name, $batch],
                    );
                },
            );

            $done[] = $name;
        }

        return $done;
    }

    /**
     * @return list<string>
     */
    public function rollback(int $steps = 1): array
    {
        if ($steps < 1) {
            throw new \InvalidArgumentException(sprintf('Rollback steps must be at least 1, got %d.', $steps));
        }

        $this->ensureRepository();

        $batches = $this->lastBatches($steps);
        if ($batches === []) {
            return [];
        }

        $schemaName = $this->connection->quote(self::REPOSITORY_TABLE);
        $migrationColumn = $this->connection->quote('migration');
        $batchColumn = $this->connection->quote('batch');

        $targets = $this->migrationsInBatches($batches);
        $filesByName = [];
        foreach ($this->migrationFiles() as $file) {
            $filesByName[$this->migrationName($file)] = $file;
        }

        $rolledBack = [];

        foreach ($targets as $name) {
            $file = $filesByName[$name] ?? null;
            if ($file === null) {
                throw new \RuntimeException(sprintf('Cannot roll back migration "%s": its file is missing from %s.', $name, $this->path));
            }

            $migration = $this->loadMigration($file);

            $this->connection->transaction(
                function (Connection $connection) use ($migration, $name, $schemaName, $migrationColumn): void {
                    $schema = new Builder($connection);

                    $this->invokeMigration($migration, 'down', $schema);

                    $connection->statement(
                        sprintf('delete from %s where %s = ?', $schemaName, $migrationColumn),
                        [$name],
                    );
                },
            );

            $rolledBack[] = $name;
        }

        return $rolledBack;
    }

    /**
     * @return list<array{migration: string, batch: int, ran: bool}>
     */
    public function status(): array
    {
        $this->ensureRepository();

        $ran = $this->ranMigrations();
        $status = [];

        foreach ($this->migrationFiles() as $file) {
            $name = $this->migrationName($file);
            $status[] = [
                'migration' => $name,
                'batch' => $ran[$name] ?? 0,
                'ran' => isset($ran[$name]),
            ];
        }

        return $status;
    }

    public function fresh(): void
    {
        (new Builder($this->connection))->dropAllTables();
        $this->migrate();
    }

    public function repositoryExists(): bool
    {
        return (new Builder($this->connection))->hasTable(self::REPOSITORY_TABLE);
    }

    private function ensureRepository(): void
    {
        if ($this->repositoryExists()) {
            return;
        }

        (new Builder($this->connection))->create(self::REPOSITORY_TABLE, static function (Blueprint $table): void {
            $table->id();
            $table->string('migration')->unique();
            $table->integer('batch');
        });
    }

    /**
     * @return list<string>
     */
    private function migrationFiles(): array
    {
        if (! is_dir($this->path)) {
            return [];
        }

        $entries = scandir($this->path);
        if ($entries === false) {
            return [];
        }

        $files = [];
        foreach ($entries as $entry) {
            if (! str_ends_with($entry, '.php')) {
                continue;
            }
            $full = $this->path.DIRECTORY_SEPARATOR.$entry;
            if (is_file($full)) {
                $files[] = $full;
            }
        }

        sort($files, SORT_STRING);

        return $files;
    }

    private function migrationName(string $file): string
    {
        $base = basename($file);

        return substr($base, 0, -strlen('.php'));
    }

    /**
     * @return array<string, int>
     */
    private function ranMigrations(): array
    {
        $schemaName = $this->connection->quote(self::REPOSITORY_TABLE);
        $migrationColumn = $this->connection->quote('migration');
        $batchColumn = $this->connection->quote('batch');

        $rows = $this->connection->select(
            sprintf('select %s as migration, %s as batch from %s', $migrationColumn, $batchColumn, $schemaName),
        );

        $map = [];
        foreach ($rows as $row) {
            $name = $row['migration'] ?? null;
            $batch = $row['batch'] ?? null;
            if (! is_string($name)) {
                continue;
            }
            $map[$name] = is_int($batch) ? $batch : (is_numeric($batch) ? (int) $batch : 0);
        }

        return $map;
    }

    private function nextBatch(): int
    {
        $schemaName = $this->connection->quote(self::REPOSITORY_TABLE);
        $batchColumn = $this->connection->quote('batch');

        $rows = $this->connection->select(sprintf('select coalesce(max(%s), 0) as max_batch from %s', $batchColumn, $schemaName));

        $value = $rows[0]['max_batch'] ?? 0;
        $max = is_int($value) ? $value : (is_numeric($value) ? (int) $value : 0);

        return $max + 1;
    }

    /**
     * @return list<int>
     */
    private function lastBatches(int $steps): array
    {
        $schemaName = $this->connection->quote(self::REPOSITORY_TABLE);
        $batchColumn = $this->connection->quote('batch');

        $rows = $this->connection->select(
            sprintf('select distinct %s as batch from %s order by %s desc limit %d', $batchColumn, $schemaName, $batchColumn, $steps),
        );

        $batches = [];
        foreach ($rows as $row) {
            $value = $row['batch'] ?? null;
            if (is_int($value)) {
                $batches[] = $value;
            } elseif (is_numeric($value)) {
                $batches[] = (int) $value;
            }
        }

        return $batches;
    }

    /**
     * @param list<int> $batches
     * @return list<string>
     */
    private function migrationsInBatches(array $batches): array
    {
        if ($batches === []) {
            return [];
        }

        $schemaName = $this->connection->quote(self::REPOSITORY_TABLE);
        $migrationColumn = $this->connection->quote('migration');
        $batchColumn = $this->connection->quote('batch');

        $placeholders = implode(', ', array_fill(0, count($batches), '?'));

        $rows = $this->connection->select(
            sprintf('select %s as migration from %s where %s in (%s)', $migrationColumn, $schemaName, $batchColumn, $placeholders),
            $batches,
        );

        $names = [];
        foreach ($rows as $row) {
            $name = $row['migration'] ?? null;
            if (is_string($name)) {
                $names[] = $name;
            }
        }

        // Reverse filename order (filenames sort ascending; reverse for rollback).
        $names = array_values(array_unique($names));
        usort($names, static fn (string $a, string $b): int => $b <=> $a);

        return $names;
    }

    private function loadMigration(string $file): object
    {
        try {
            $migration = require $file;
        } catch (\Throwable $error) {
            throw new \RuntimeException(
                sprintf('Failed to load migration "%s": %s', $file, $error->getMessage()),
                0,
                $error,
            );
        }

        if (! is_object($migration)) {
            throw new \RuntimeException(sprintf('Invalid migration "%s": expected a returned object, got %s.', $file, get_debug_type($migration)));
        }

        foreach (['up', 'down'] as $method) {
            if (! method_exists($migration, $method) || ! is_callable([$migration, $method])) {
                throw new \RuntimeException(sprintf('Invalid migration "%s": missing public method %s().', $file, $method));
            }
        }

        return $migration;
    }

    private function invokeMigration(object $migration, string $method, Builder $schema): void
    {
        /** @var callable(Builder): void $callback */
        $callback = [$migration, $method];
        $callback($schema);
    }
}
