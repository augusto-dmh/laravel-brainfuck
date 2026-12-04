<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

use RuntimeException;

/**
 * Raised when a queued payload or connection cannot be processed.
 */
class QueueException extends RuntimeException
{
}
