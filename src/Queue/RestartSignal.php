<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

use Laravel\Brainfuck\Cache\Repository;

/**
 * A cooperative restart signal for long-running workers.
 *
 * A deploy cannot replace the code of a worker that is already running, so
 * queue:restart writes a timestamp to the cache and every worker started
 * before that timestamp exits after the job it is holding.
 */
final class RestartSignal
{
    public const CACHE_KEY = 'brainfuck.queue.restart';

    public function __construct(
        private readonly Repository $cache,
        private readonly int $startedAt,
    ) {
    }

    public static function trigger(Repository $cache): int
    {
        $time = time();
        $cache->forever(self::CACHE_KEY, $time);

        return $time;
    }

    public function requested(): bool
    {
        $value = $this->cache->get(self::CACHE_KEY, 0);

        return is_numeric($value) && (int) $value > $this->startedAt;
    }
}
