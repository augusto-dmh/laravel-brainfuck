<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Queue\QueueManager;

/**
 * @method static \Laravel\Brainfuck\Queue\Queue connection(string|null $name = null)
 * @method static string push(\Laravel\Brainfuck\Queue\Job $job, string|null $queue = null)
 * @method static string later(int $delay, \Laravel\Brainfuck\Queue\Job $job, string|null $queue = null)
 * @method static string pushRaw(array<string, mixed> $payload, string|null $queue = null, int $delay = 0)
 * @method static \Laravel\Brainfuck\Queue\QueueJob|null pop(string|null $queue = null)
 * @method static void delete(\Laravel\Brainfuck\Queue\QueueJob $job)
 * @method static void release(\Laravel\Brainfuck\Queue\QueueJob $job, int $delay = 0)
 * @method static int size(string|null $queue = null)
 * @method static int clear(string|null $queue = null)
 * @method static \Laravel\Brainfuck\Queue\FailedJobRepository failed()
 * @method static string defaultConnection()
 */
final class Queue extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return QueueManager::class;
    }
}
