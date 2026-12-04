<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Workflow;

use Throwable;

/**
 * The details of a workflow that exhausted its retries.
 */
final class WorkflowFailure
{
    public function __construct(
        public readonly string $executionId,
        public readonly string $step,
        public readonly string $message,
        public readonly Throwable $exception,
    ) {
    }
}
