<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database;

use InvalidArgumentException;
use RuntimeException;

final class Connection
{
    /** @var 'sqlite'|'mysql'|'pgsql' */
    private readonly string $driver;

    /** @var array<string, mixed> */
    private readonly array $config;

    private ?\PDO $pdo = null;

    private int $savepointLevel = 0;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(array $config)
    {
        $driver = strtolower((string) ($config['driver'] ?? 'sqlite'));

        $this->driver = match ($driver) {
            'sqlite', 'mysql', 'pgsql' => $driver,
            default => throw new InvalidArgumentException(sprintf('Unsupported database driver [%s].', $driver)),
        };

        $this->config = $config;
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function pdo(): \PDO
    {
        if ($this->pdo === null) {
            $this->pdo = $this->createPdo();
        }

        return $this->pdo;
    }

    /**
     * @param  list<mixed>  $bindings
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $bindings = []): array
    {
        $statement = $this->prepare($sql);
        $statement->execute($bindings);

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * @param  list<mixed>  $bindings
     */
    public function statement(string $sql, array $bindings = []): int
    {
        $statement = $this->prepare($sql);
        $statement->execute($bindings);

        return $statement->rowCount();
    }

    public function lastInsertId(): string
    {
        $id = $this->pdo()->lastInsertId();
        if ($id === false) {
            throw new RuntimeException('Unable to retrieve the last insert id.');
        }

        return $id;
    }

    /**
     * @param  \Closure(self): mixed  $callback
     */
    public function transaction(\Closure $callback): mixed
    {
        $pdo = $this->pdo();

        if ($pdo->inTransaction()) {
            return $this->savepoint($callback);
        }

        $pdo->beginTransaction();
        try {
            $result = $callback($this);
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
        $pdo->commit();

        return $result;
    }

    public function quote(string $identifier): string
    {
        $quote = $this->driver === 'mysql' ? '`' : '"';
        $quoted = [];

        foreach (explode('.', $identifier) as $part) {
            $part = trim($part);
            if ($part === '*') {
                $quoted[] = '*';
                continue;
            }
            $quoted[] = $quote.str_replace($quote, $quote.$quote, $part).$quote;
        }

        return implode('.', $quoted);
    }

    public function table(string $table): QueryBuilder
    {
        return new QueryBuilder($this, $table);
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        $sql = match ($this->driver) {
            'sqlite' => "select name from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name",
            'mysql' => "select table_name as name from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE' order by table_name",
            'pgsql' => "select table_name as name from information_schema.tables where table_schema = 'public' and table_type = 'BASE TABLE' order by table_name",
        };

        $tables = [];
        foreach ($this->select($sql) as $row) {
            $name = $row['name'] ?? null;
            if (is_string($name)) {
                $tables[] = $name;
            }
        }

        return $tables;
    }

    /**
     * @param  \Closure(self): mixed  $callback
     */
    private function savepoint(\Closure $callback): mixed
    {
        $name = 'brainfuck_sp_'.$this->savepointLevel;
        $this->savepointLevel++;
        $this->pdo()->exec('savepoint '.$name);

        try {
            $result = $callback($this);
        } catch (\Throwable $exception) {
            $this->savepointLevel--;
            $this->pdo()->exec('rollback to savepoint '.$name);
            $this->pdo()->exec('release savepoint '.$name);
            throw $exception;
        }

        $this->pdo()->exec('release savepoint '.$name);
        $this->savepointLevel--;

        return $result;
    }

    private function prepare(string $sql): \PDOStatement
    {
        $statement = $this->pdo()->prepare($sql);
        if ($statement === false) {
            throw new RuntimeException(sprintf('Failed to prepare statement: %s', $sql));
        }

        return $statement;
    }

    private function createPdo(): \PDO
    {
        $username = (string) ($this->config['username'] ?? '');
        $password = (string) ($this->config['password'] ?? '');

        $options = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
            \PDO::ATTR_STRINGIFY_FETCHES => false,
        ];

        return new \PDO($this->buildDsn(), $username, $password, $options);
    }

    private function buildDsn(): string
    {
        return match ($this->driver) {
            'sqlite' => $this->sqliteDsn(),
            'mysql' => $this->mysqlDsn(),
            'pgsql' => $this->pgsqlDsn(),
        };
    }

    private function sqliteDsn(): string
    {
        $database = trim((string) ($this->config['database'] ?? ':memory:'));
        if ($database === '') {
            $database = ':memory:';
        }

        if ($database !== ':memory:' && ! str_starts_with($database, 'file:')) {
            $directory = dirname($database);
            if ($directory !== '.' && ! is_dir($directory)) {
                if (! @mkdir($directory, 0777, true) && ! is_dir($directory)) {
                    throw new RuntimeException(sprintf('Unable to create database directory [%s].', $directory));
                }
            }
        }

        return 'sqlite:'.$database;
    }

    private function mysqlDsn(): string
    {
        $parts = [
            'host='.(string) ($this->config['host'] ?? '127.0.0.1'),
            'port='.(int) ($this->config['port'] ?? 3306),
        ];

        $database = (string) ($this->config['database'] ?? '');
        if ($database !== '') {
            $parts[] = 'dbname='.$database;
        }
        $parts[] = 'charset='.(string) ($this->config['charset'] ?? 'utf8mb4');

        return 'mysql:'.implode(';', $parts);
    }

    private function pgsqlDsn(): string
    {
        $parts = [
            'host='.(string) ($this->config['host'] ?? '127.0.0.1'),
            'port='.(int) ($this->config['port'] ?? 5432),
        ];

        $database = (string) ($this->config['database'] ?? '');
        if ($database !== '') {
            $parts[] = 'dbname='.$database;
        }

        return 'pgsql:'.implode(';', $parts);
    }
}
