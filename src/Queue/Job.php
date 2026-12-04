<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

/**
 * A queued job: a class with handle() that the worker can execute.
 */
interface Job
{
    public function handle(): void;
}
