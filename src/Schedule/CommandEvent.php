<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Schedule;

/**
 * A scheduled console command, for example "queue:work --stop-when-empty".
 *
 * The command runs in-process through the console application, so its output
 * is captured and returned with the result.
 */
final class CommandEvent extends Event
{
    public function __construct(private readonly string $command)
    {
        parent::__construct('brainfuck '.$command);
    }

    public function command(): string
    {
        return $this->command;
    }

    /**
     * @return list<string>
     */
    public function arguments(): array
    {
        $parts = preg_split('/\s+/', trim($this->command)) ?: [];

        return array_values(array_map(
            static fn (string $part): string => trim($part, "\"'"),
            array_filter($parts, static fn (string $part): bool => $part !== ''),
        ));
    }
}
