<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

use Laravel\Brainfuck\Support\Str;
use Throwable;

/**
 * Persists and retries failed jobs.
 */
final class FailedJobRepository
{
    public function record(QueueJob $job, Throwable $exception): FailedJob
    {
        return FailedJob::create([
            'id' => Str::uuid(),
            'queue' => $job->queue(),
            'payload' => $job->payload(),
            'exception' => $exception::class.': '.$exception->getMessage(),
            'failed_at' => time(),
        ]);
    }

    /** @return list<FailedJob> */
    public function all(): array
    {
        $jobs = FailedJob::query()->orderBy('failed_at', 'desc')->get();

        return array_values(array_filter($jobs, static fn (mixed $job): bool => $job instanceof FailedJob));
    }

    public function find(int|string $id): ?FailedJob
    {
        $job = FailedJob::query()->where('id', (string) $id)->first();

        return $job instanceof FailedJob ? $job : null;
    }

    public function count(): int
    {
        return FailedJob::query()->count();
    }

    /**
     * Re-push a failed job and remove it from the failed table.
     */
    public function retry(FailedJob $failed, QueueManager $queue): bool
    {
        $payload = $failed->getAttribute('payload');

        if (! is_array($payload)) {
            return false;
        }

        $queueName = $failed->getAttribute('queue');
        $queue->pushRaw($payload, is_string($queueName) ? $queueName : null);

        return $failed->delete();
    }

    public function flush(): int
    {
        return FailedJob::query()->delete();
    }
}
