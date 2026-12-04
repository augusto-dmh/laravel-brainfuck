<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

/**
 * A timer that cannot interrupt anything.
 *
 * The worker still enforces a timeout, but only after the job returns: an
 * overrun is then treated as a failed attempt instead of being cut short.
 */
final class NullAlarm implements Alarm
{
    public function available(): bool
    {
        return false;
    }

    public function arm(int $seconds, \Closure $onExpire): void
    {
    }

    public function disarm(): void
    {
    }
}
