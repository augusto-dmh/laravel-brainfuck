<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue\Jobs;

use Laravel\Brainfuck\Machine;
use Laravel\Brainfuck\Queue\HasMaxTries;
use Laravel\Brainfuck\Queue\Job;
use RuntimeException;

/**
 * Runs a Brainfuck program as a queued job and appends its output to a log.
 */
final class BrainfuckJob implements Job, HasMaxTries
{
    public function __construct(
        private readonly string $source,
        private readonly string $input = '',
        private readonly string $outputPath = '',
        private readonly int $stepLimit = 10_000_000,
    ) {
    }

    public function handle(): void
    {
        $output = (new Machine(stepLimit: $this->stepLimit))->run($this->source, $this->input);

        if ($this->outputPath === '') {
            return;
        }

        $directory = dirname($this->outputPath);

        if (! is_dir($directory) && ! @mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException("Unable to create the job output directory [{$directory}].");
        }

        if (@file_put_contents($this->outputPath, $output, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException("Unable to write the job output [{$this->outputPath}].");
        }
    }

    public function maxTries(): int
    {
        return 1;
    }
}
