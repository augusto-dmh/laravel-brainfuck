<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

/**
 * Delivers timeouts with SIGALRM.
 *
 * The handler runs between opcodes, so it interrupts sleep(), file and network
 * waits and userland loops. It cannot interrupt a blocking database query: the
 * signal is delivered when control returns to PHP.
 */
final class PcntlAlarm implements Alarm
{
    public function available(): bool
    {
        return function_exists('pcntl_async_signals')
            && function_exists('pcntl_signal')
            && function_exists('pcntl_alarm');
    }

    public function arm(int $seconds, \Closure $onExpire): void
    {
        if (! $this->available()) {
            throw new QueueException('Timeouts require the pcntl extension. Install it or use the elapsed-time fallback.');
        }

        pcntl_async_signals(true);
        pcntl_signal(SIGALRM, $onExpire);
        pcntl_alarm(max(1, $seconds));
    }

    public function disarm(): void
    {
        if (! $this->available()) {
            return;
        }

        pcntl_signal(SIGALRM, SIG_IGN);
        pcntl_alarm(0);
    }
}
