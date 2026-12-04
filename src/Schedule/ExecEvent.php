<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Schedule;

/**
 * A scheduled shell command, run through proc_open with captured output.
 */
final class ExecEvent extends Event
{
    public function __construct(private readonly string $command)
    {
        parent::__construct($command);
    }

    public function command(): string
    {
        return $this->command;
    }
}
