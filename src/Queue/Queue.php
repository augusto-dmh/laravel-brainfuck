<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

interface Queue
{
    public function push(Job $job, ?string $queue = null): string;

    public function later(int $delay, Job $job, ?string $queue = null): string;

    /**
     * Push an already serialized payload (used by failed-job retries).
     *
     * @param  array<string, mixed>  $payload
     */
    public function pushRaw(array $payload, ?string $queue = null, int $delay = 0): string;

    public function pop(?string $queue = null): ?QueueJob;

    public function delete(QueueJob $job): void;

    public function release(QueueJob $job, int $delay = 0): void;

    public function size(?string $queue = null): int;

    public function clear(?string $queue = null): int;
}
