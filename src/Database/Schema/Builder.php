<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database\Schema;

use Laravel\Brainfuck\Database\Connection;

final class Builder
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function create(string $table, \Closure $callback): void
    {
        $blueprint = new Blueprint($table, $callback);

        foreach ($this->createTableStatements($blueprint) as $sql) {
            $this->connection->statement($sql);
        }
    }

    public function table(string $table, \Closure $callback): void
    {
        $blueprint = new Blueprint($table, $callback);

        foreach ($this->alterTableStatements($blueprint) as $sql) {
            $this->connection->statement($sql);
        }
    }

    public function drop(string $table): void
    {
        $this->connection->statement(sprintf('drop table %s', $this->quoteIdentifier($table)));
    }

    public function dropIfExists(string $table): void
    {
        $this->connection->statement(sprintf('drop table if exists %s', $this->quoteIdentifier($table)));
    }

    public function hasTable(string $table): bool
    {
        return in_array($table, $this->tables(), true);
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        return $this->connection->tables();
    }

    public function dropAllTables(): void
    {
        foreach ($this->tables() as $table) {
            $this->drop($table);
        }

        if ($this->driverKind() === 'sqlite' && $this->sqliteSequenceExists()) {
            $this->connection->statement('delete from sqlite_sequence');
        }
    }

    public function getConnection(): Connection
    {
        return $this->connection;
    }

    /**
     * @return list<string>
     */
    private function createTableStatements(Blueprint $blueprint): array
    {
        $table = $blueprint->table();
        $definitions = [];

        foreach ($blueprint->columns() as $column) {
            $definitions[] = $this->columnDefinition($column);
        }

        $primary = $this->primaryColumns($blueprint);
        if ($primary !== []) {
            $quoted = array_map(fn (string $name): string => $this->quoteIdentifier($name), $primary);
            $definitions[] = 'primary key ('.implode(', ', $quoted).')';
        }

        $statements = [sprintf('create table %s (%s)', $this->quoteIdentifier($table), implode(', ', $definitions))];

        foreach ($this->indexDefinitions($blueprint) as $index) {
            $statements[] = $index;
        }

        return $statements;
    }

    /**
     * @return list<string>
     */
    private function alterTableStatements(Blueprint $blueprint): array
    {
        $table = $blueprint->table();
        $kind = $this->driverKind();

        foreach ($blueprint->commands() as $command) {
            if ($command['type'] === 'primary') {
                throw new \InvalidArgumentException(sprintf(
                    'Unsupported alteration on table "%s": adding a primary key to an existing table is not supported; recreate the table.',
                    $table,
                ));
            }
            if ($command['type'] !== 'index' && $command['type'] !== 'unique') {
                throw new \InvalidArgumentException(sprintf(
                    'Unsupported alteration on table "%s": command "%s" is not supported.',
                    $table,
                    $command['type'],
                ));
            }
        }

        $statements = [];

        foreach ($blueprint->columns() as $column) {
            $options = $column->options();

            if ((bool) ($options['autoIncrement'] ?? false)) {
                throw new \InvalidArgumentException(sprintf(
                    'Unsupported alteration on table "%s": cannot add auto-increment primary key column "%s" to an existing table; recreate the table.',
                    $table,
                    $column->name(),
                ));
            }
            if ((bool) ($options['primary'] ?? false)) {
                throw new \InvalidArgumentException(sprintf(
                    'Unsupported alteration on table "%s": cannot add primary key column "%s" to an existing table; recreate the table.',
                    $table,
                    $column->name(),
                ));
            }

            $nullable = (bool) ($options['nullable'] ?? false);
            $hasDefault = array_key_exists('default', $options);
            if ($kind === 'sqlite' && ! $nullable && ! $hasDefault) {
                throw new \InvalidArgumentException(sprintf(
                    'Unsupported alteration on table "%s": cannot add NOT NULL column "%s" without a default value on SQLite.',
                    $table,
                    $column->name(),
                ));
            }

            $statements[] = sprintf(
                'alter table %s add column %s',
                $this->quoteIdentifier($table),
                $this->columnDefinition($column),
            );
        }

        foreach ($this->indexDefinitions($blueprint) as $index) {
            $statements[] = $index;
        }

        return $statements;
    }

    /**
     * @return list<string>
     */
    private function primaryColumns(Blueprint $blueprint): array
    {
        $names = [];

        foreach ($blueprint->columns() as $column) {
            $options = $column->options();
            if ((bool) ($options['primary'] ?? false) && ! (bool) ($options['autoIncrement'] ?? false)) {
                $names[] = $column->name();
            }
        }

        foreach ($blueprint->commands() as $command) {
            if ($command['type'] === 'primary') {
                foreach ($command['columns'] as $name) {
                    $names[] = $name;
                }
            }
        }

        // Auto-increment columns already carry an inline primary key; never duplicate them.
        $autoIncrement = [];
        foreach ($blueprint->columns() as $column) {
            if ((bool) ($column->options()['autoIncrement'] ?? false)) {
                $autoIncrement[] = $column->name();
            }
        }

        $names = array_values(array_filter(
            $names,
            static fn (string $name): bool => ! in_array($name, $autoIncrement, true),
        ));

        return array_values(array_unique($names));
    }

    /**
     * @return list<string>
     */
    private function indexDefinitions(Blueprint $blueprint): array
    {
        $table = $blueprint->table();
        $indexes = [];

        // Column-level flags.
        foreach ($blueprint->columns() as $column) {
            $options = $column->options();
            if ((bool) ($options['unique'] ?? false)) {
                $indexes[] = ['unique', [$column->name()]];
            }
            if ((bool) ($options['index'] ?? false)) {
                $indexes[] = ['index', [$column->name()]];
            }
        }

        // Blueprint-level commands.
        foreach ($blueprint->commands() as $command) {
            if ($command['type'] === 'unique') {
                $indexes[] = ['unique', $command['columns']];
            } elseif ($command['type'] === 'index') {
                $indexes[] = ['index', $command['columns']];
            }
        }

        $sql = [];
        $seen = [];
        foreach ($indexes as $index) {
            [$type, $columns] = $index;
            if ($columns === []) {
                continue;
            }
            $key = $type.'|'.implode('|', $columns);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $name = $table.'_'.implode('_', $columns).'_'.$type;
            $quotedTable = $this->quoteIdentifier($table);
            $quotedColumns = implode(', ', array_map(fn (string $c): string => $this->quoteIdentifier($c), $columns));
            $keyword = $type === 'unique' ? 'create unique index' : 'create index';

            $sql[] = sprintf('%s %s on %s (%s)', $keyword, $this->quoteIdentifier($name), $quotedTable, $quotedColumns);
        }

        return $sql;
    }

    private function columnDefinition(Column $column): string
    {
        $name = $this->quoteIdentifier($column->name());
        $options = $column->options();

        if ((bool) ($options['autoIncrement'] ?? false)) {
            return $this->autoIncrementDefinition($name, $column);
        }

        $definition = $name.' '.$this->columnTypeSql($column);

        $nullable = (bool) ($options['nullable'] ?? false);
        if (! $nullable) {
            $definition .= ' not null';
        }

        if (array_key_exists('default', $options)) {
            $definition .= ' default '.$this->defaultSql($options['default']);
        }

        return $definition;
    }

    private function autoIncrementDefinition(string $quotedName, Column $column): string
    {
        $kind = $this->driverKind();
        $isBigint = strtolower($column->type()) === 'bigint';

        return match ($kind) {
            'mysql' => $quotedName.' '.($isBigint ? 'bigint' : 'int').' unsigned not null auto_increment primary key',
            'pgsql' => $quotedName.' '.($isBigint ? 'bigserial' : 'serial').' primary key',
            default => $quotedName.' integer primary key autoincrement',
        };
    }

    private function columnTypeSql(Column $column): string
    {
        $kind = $this->driverKind();
        $type = $this->normalizeType($column->type());
        $options = $column->options();
        $length = isset($options['length']) && is_int($options['length']) ? $options['length'] : 255;

        if ($kind === 'mysql') {
            return match ($type) {
                'string' => 'varchar('.$length.')',
                'text' => 'text',
                'integer' => 'int',
                'bigint' => 'bigint',
                'boolean' => 'boolean',
                'datetime' => 'datetime',
                'timestamp' => 'timestamp',
                default => $type,
            };
        }

        if ($kind === 'pgsql') {
            return match ($type) {
                'string' => 'varchar('.$length.')',
                'text' => 'text',
                'integer' => 'integer',
                'bigint' => 'bigint',
                'boolean' => 'boolean',
                'datetime' => 'timestamp',
                'timestamp' => 'timestamp',
                default => $type,
            };
        }

        // SQLite (and any other driver): emit clear, portable column types.
        return match ($type) {
            'string' => 'varchar('.$length.')',
            'text' => 'text',
            'integer' => 'integer',
            'bigint' => 'bigint',
            'boolean' => 'boolean',
            'datetime' => 'datetime',
            'timestamp' => 'timestamp',
            default => $type,
        };
    }

    private function normalizeType(string $type): string
    {
        $lower = strtolower($type);

        return match ($lower) {
            'string', 'varchar' => 'string',
            'text' => 'text',
            'integer', 'int' => 'integer',
            'bigint', 'biginteger' => 'bigint',
            'boolean', 'bool' => 'boolean',
            'datetime' => 'datetime',
            'timestamp' => 'timestamp',
            default => $lower,
        };
    }

    private function defaultSql(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return $this->formatFloat($value);
        }
        if (is_string($value)) {
            return $this->quoteString($value);
        }
        if ($value instanceof \Stringable) {
            return $this->quoteString((string) $value);
        }

        throw new \InvalidArgumentException(sprintf(
            'Unsupported default value of type %s; only null, bool, int, float, string are supported.',
            get_debug_type($value),
        ));
    }

    private function formatFloat(float $value): string
    {
        if (is_nan($value) || is_infinite($value)) {
            throw new \InvalidArgumentException('Unsupported float default: NAN/INF cannot be expressed as a SQL literal.');
        }

        $formatted = var_export($value, true);
        // var_export can emit e.g. "1.0E+15"; SQLite accepts it. Normalise a bare integer-valued float.
        return $formatted;
    }

    private function quoteString(string $value): string
    {
        $quoted = $this->connection->pdo()->quote($value);

        return $quoted === false ? "'".str_replace("'", "''", $value)."'" : $quoted;
    }

    private function quoteIdentifier(string $identifier): string
    {
        return $this->connection->quote($identifier);
    }

    private function driverKind(): string
    {
        $driver = strtolower($this->connection->driver());

        if ($driver === 'mysql' || $driver === 'mariadb') {
            return 'mysql';
        }
        if ($driver === 'pgsql' || $driver === 'postgres' || $driver === 'postgresql' || $driver === 'pg') {
            return 'pgsql';
        }
        if ($driver === 'sqlite' || $driver === 'sqlite3') {
            return 'sqlite';
        }

        return 'sqlite';
    }

    private function sqliteSequenceExists(): bool
    {
        $rows = $this->connection->select(
            "select name from sqlite_master where type = 'table' and name = 'sqlite_sequence'",
        );

        return $rows !== [];
    }
}
