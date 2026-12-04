<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Schedule;

use Laravel\Brainfuck\Queue\Job;

/**
 * A scheduled job pushed onto the queue.
 */
final class JobEvent extends Event
{
    public function __construct(
        private readonly Job $job,
        private readonly ?string $queue = null,
    ) {
        parent::__construct($job::class);
    }

    public function job(): Job
    {
        return $this->job;
    }

    public function queue(): ?string
    {
        return $this->queue;
    }
}
