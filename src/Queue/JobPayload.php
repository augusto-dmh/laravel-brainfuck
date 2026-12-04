<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

use Throwable;

/**
 * Serializes a job object into a JSON-friendly payload.
 *
 * PHP serialization keeps constructor data, nested value objects and model
 * attributes intact. Closures and resources are rejected with a clear error.
 */
final class JobPayload
{
    /**
     * @return array{displayName: string, job: string, maxTries: int, timeout: int}
     */
    public static function make(Job $job): array
    {
        try {
            $serialized = serialize($job);
        } catch (Throwable $exception) {
            throw new QueueException('The job ['.$job::class.'] cannot be serialized: '.$exception->getMessage(), 0, $exception);
        }

        return [
            'displayName' => $job::class,
            'job' => base64_encode($serialized),
            'maxTries' => $job instanceof HasMaxTries ? $job->maxTries() : 3,
            // Zero means "use the worker timeout", as in Laravel.
            'timeout' => $job instanceof HasTimeout ? $job->timeout() : 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function restore(array $payload): Job
    {
        $encoded = $payload['job'] ?? null;

        if (! is_string($encoded) || $encoded === '') {
            throw new QueueException('The queued payload has no serialized job.');
        }

        $serialized = base64_decode($encoded, true);

        if ($serialized === false) {
            throw new QueueException('The queued payload is not valid base64.');
        }

        $job = @unserialize($serialized, ['allowed_classes' => true]);

        if (! $job instanceof Job) {
            throw new QueueException('The queued payload did not contain a job.');
        }

        return $job;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function displayName(array $payload): string
    {
        $name = $payload['displayName'] ?? null;

        return is_string($name) && $name !== '' ? $name : 'Job';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function maxTries(array $payload): int
    {
        $tries = $payload['maxTries'] ?? 3;

        return is_int($tries) && $tries > 0 ? $tries : 3;
    }

    /**
     * The job's own timeout; zero defers to the worker option.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function timeout(array $payload): int
    {
        $timeout = $payload['timeout'] ?? 0;

        return is_int($timeout) && $timeout > 0 ? $timeout : 0;
    }
}
