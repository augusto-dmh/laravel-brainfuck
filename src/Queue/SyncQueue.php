<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

use Laravel\Brainfuck\Support\Str;

/**
 * Executes jobs immediately, in the current process.
 */
final class SyncQueue implements Queue
{
    public function push(Job $job, ?string $queue = null): string
    {
        return $this->pushRaw(JobPayload::make($job), $queue);
    }

    public function later(int $delay, Job $job, ?string $queue = null): string
    {
        return $this->push($job, $queue);
    }

    public function pushRaw(array $payload, ?string $queue = null, int $delay = 0): string
    {
        $id = Str::uuid();
        $job = new QueueJob($id, $queue ?? 'default', $payload, 1, time());
        $job->fire();

        return $id;
    }

    public function pop(?string $queue = null): ?QueueJob
    {
        return null;
    }

    public function delete(QueueJob $job): void
    {
    }

    public function release(QueueJob $job, int $delay = 0): void
    {
    }

    public function size(?string $queue = null): int
    {
        return 0;
    }

    public function clear(?string $queue = null): int
    {
        return 0;
    }
}
