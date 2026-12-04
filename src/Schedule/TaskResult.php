<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Schedule;

/**
 * The outcome of one scheduled event.
 */
final class TaskResult
{
    public const STATUS_RAN = 'ran';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    private function __construct(
        public readonly string $description,
        public readonly string $status,
        public readonly int $exitCode,
        public readonly string $output,
        public readonly float $duration,
    ) {
    }

    public static function ran(string $description, int $exitCode, string $output, float $duration): self
    {
        return new self(
            $description,
            $exitCode === 0 ? self::STATUS_RAN : self::STATUS_FAILED,
            $exitCode,
            $output,
            $duration,
        );
    }

    public static function skipped(string $description, string $reason): self
    {
        return new self($description, self::STATUS_SKIPPED, 0, $reason, 0.0);
    }

    public function succeeded(): bool
    {
        return $this->status === self::STATUS_RAN;
    }
}
