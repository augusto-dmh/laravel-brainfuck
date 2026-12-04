<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database;

use InvalidArgumentException;

final class DatabaseManager
{
    /** @var array<string, mixed> */
    private readonly array $config;

    /** @var array<string, Connection> */
    private array $connections = [];

    private string $defaultConnection;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(array $config)
    {
        $this->config = $config;

        $default = $config['default'] ?? null;
        $this->defaultConnection = is_string($default) && $default !== '' ? $default : 'sqlite';
    }

    public function connection(?string $name = null): Connection
    {
        $name ??= $this->defaultConnection;

        if (isset($this->connections[$name])) {
            return $this->connections[$name];
        }

        $connections = $this->config['connections'] ?? null;
        $connectionConfig = is_array($connections) ? ($connections[$name] ?? null) : null;
        if (! is_array($connectionConfig)) {
            throw new InvalidArgumentException(sprintf('Database connection [%s] is not configured.', $name));
        }

        /** @var array<string, mixed> $typedConfig */
        $typedConfig = $connectionConfig;
        $connection = new Connection($typedConfig);
        $this->connections[$name] = $connection;

        return $connection;
    }

    public function table(string $table, ?string $connection = null): QueryBuilder
    {
        return $this->connection($connection)->table($table);
    }

    public function schema(?string $connection = null): Schema\Builder
    {
        return new Schema\Builder($this->connection($connection));
    }

    public function getDefaultConnection(): string
    {
        return $this->defaultConnection;
    }

    public function setDefaultConnection(string $name): void
    {
        $this->defaultConnection = $name;
    }
}
