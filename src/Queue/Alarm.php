<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

/**
 * A one-shot timer the worker arms around a job so a hung job cannot block the
 * queue forever.
 *
 * Implementations decide how the timeout is delivered: the pcntl driver throws
 * into the running job; the null driver cannot interrupt, so the worker
 * compares the elapsed time after the job returns.
 */
interface Alarm
{
    public function available(): bool;

    /**
     * Arm the alarm. $onExpire runs when the timer fires.
     *
     * @param  \Closure(): void  $onExpire
     */
    public function arm(int $seconds, \Closure $onExpire): void;

    public function disarm(): void;
}
