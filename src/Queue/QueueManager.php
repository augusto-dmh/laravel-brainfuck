<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

use Laravel\Brainfuck\Foundation\Application;

/**
 * Resolves queue connections and exposes the default connection.
 */
final class QueueManager
{
    /** @var array<string, Queue> */
    private array $connections = [];

    private ?FailedJobRepository $failed = null;

    public function __construct(private readonly Application $application)
    {
    }

    public function connection(?string $name = null): Queue
    {
        $name ??= $this->defaultConnection();

        if (isset($this->connections[$name])) {
            return $this->connections[$name];
        }

        $config = $this->application->config()->get('queue.connections.'.$name);
        $config = is_array($config) ? $config : [];
        $driver = $config['driver'] ?? $name;

        return $this->connections[$name] = match ($driver) {
            'sync' => new SyncQueue(),
            'database' => new DatabaseQueue(
                $this->application->db()->connection($this->stringConfig($config, 'connection')),
                $this->stringConfig($config, 'table') ?? 'jobs',
                $this->intConfig($config, 'retry_after', 90),
            ),
            default => throw new QueueException("The queue driver [{$driver}] is not supported."),
        };
    }

    public function defaultConnection(): string
    {
        $name = $this->application->config()->get('queue.default', 'sync');

        return is_string($name) && $name !== '' ? $name : 'sync';
    }

    public function push(Job $job, ?string $queue = null): string
    {
        return $this->connection()->push($job, $queue);
    }

    public function later(int $delay, Job $job, ?string $queue = null): string
    {
        return $this->connection()->later($delay, $job, $queue);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function pushRaw(array $payload, ?string $queue = null, int $delay = 0): string
    {
        return $this->connection()->pushRaw($payload, $queue, $delay);
    }

    public function pop(?string $queue = null): ?QueueJob
    {
        return $this->connection()->pop($queue);
    }

    public function delete(QueueJob $job): void
    {
        $this->connection()->delete($job);
    }

    public function release(QueueJob $job, int $delay = 0): void
    {
        $this->connection()->release($job, $delay);
    }

    public function size(?string $queue = null): int
    {
        return $this->connection()->size($queue);
    }

    public function clear(?string $queue = null): int
    {
        return $this->connection()->clear($queue);
    }

    public function failed(): FailedJobRepository
    {
        if ($this->failed !== null) {
            return $this->failed;
        }

        return $this->failed = new FailedJobRepository();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function stringConfig(array $config, string $key): ?string
    {
        $value = $config[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function intConfig(array $config, string $key, int $default): int
    {
        $value = $config[$key] ?? null;

        return is_int($value) ? $value : $default;
    }
}
