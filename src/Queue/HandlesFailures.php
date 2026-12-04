<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

use Throwable;

/**
 * Jobs that want to react to their own terminal failure implement this.
 *
 * The worker calls failed() after the last attempt has been recorded, so the
 * hook can roll back application state, mark a workflow failed or alert.
 */
interface HandlesFailures
{
    public function failed(Throwable $exception): void;
}
