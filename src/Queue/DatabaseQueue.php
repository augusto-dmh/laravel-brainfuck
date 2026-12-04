<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

use Laravel\Brainfuck\Database\Connection;
use Laravel\Brainfuck\Support\Str;

/**
 * A database-backed queue.
 *
 * Reservation is an atomic conditional UPDATE, so concurrent workers cannot
 * own the same row. Rows whose reservation is older than retry_after become
 * available again.
 */
final class DatabaseQueue implements Queue
{
    private readonly string $table;

    public function __construct(
        private readonly Connection $connection,
        string $table = 'jobs',
        private readonly int $retryAfter = 90,
    ) {
        $this->table = $table;

        if ($this->retryAfter < 1) {
            throw new QueueException('The retry-after value must be at least one second.');
        }
    }

    public function push(Job $job, ?string $queue = null): string
    {
        return $this->pushRaw(JobPayload::make($job), $queue);
    }

    public function later(int $delay, Job $job, ?string $queue = null): string
    {
        return $this->pushRaw(JobPayload::make($job), $queue, $delay);
    }

    public function pushRaw(array $payload, ?string $queue = null, int $delay = 0): string
    {
        // Time-ordered ids keep ORDER BY id a first-in, first-out order on every
        // database driver, without an auto-increment column.
        $id = Str::orderedUuid();
        $now = time();

        $this->connection->table($this->unquotedTable())->insert([
            'id' => $id,
            'queue' => $queue ?? 'default',
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'attempts' => 0,
            'available_at' => $now + max(0, $delay),
            'reserved_at' => null,
            'created_at' => $now,
        ]);

        return $id;
    }

    public function pop(?string $queue = null): ?QueueJob
    {
        $queue ??= 'default';
        $now = time();
        $table = $this->connection->quote($this->table);

        $rows = $this->connection->select(
            "SELECT * FROM {$table} WHERE queue = ? AND available_at <= ? AND (reserved_at IS NULL OR reserved_at <= ?) ORDER BY id ASC LIMIT 10",
            [$queue, $now, $now - $this->retryAfter],
        );
        foreach ($rows as $row) {
            $id = (string) $row['id'];
            $reservedAt = $row['reserved_at'] === null ? null : (int) $row['reserved_at'];
            $affected = $this->connection->statement(
                "UPDATE {$table} SET reserved_at = ?, attempts = attempts + 1 WHERE id = ? AND (reserved_at IS NULL OR reserved_at = ?)",
                [$now, $id, $reservedAt],
            );

            if ($affected !== 1) {
                continue;
            }

            $payload = json_decode((string) $row['payload'], true);

            if (! is_array($payload)) {
                throw new QueueException("The queued payload [{$id}] is not valid JSON.");
            }

            return new QueueJob(
                id: $id,
                queue: (string) $row['queue'],
                payload: $payload,
                attempts: ((int) $row['attempts']) + 1,
                reservedAt: $now,
            );
        }

        return null;
    }

    public function delete(QueueJob $job): void
    {
        $this->connection->table($this->unquotedTable())->where('id', $job->id())->delete();
    }

    public function release(QueueJob $job, int $delay = 0): void
    {
        $this->connection->table($this->unquotedTable())->where('id', $job->id())->update([
            'reserved_at' => null,
            'available_at' => time() + max(0, $delay),
        ]);
    }

    public function size(?string $queue = null): int
    {
        return $this->connection->table($this->unquotedTable())
            ->where('queue', $queue ?? 'default')
            ->count();
    }

    public function clear(?string $queue = null): int
    {
        return $this->connection->table($this->unquotedTable())
            ->where('queue', $queue ?? 'default')
            ->delete();
    }

    private function unquotedTable(): string
    {
        return $this->table;
    }
}
