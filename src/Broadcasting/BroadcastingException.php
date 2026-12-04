<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Broadcasting;

use RuntimeException;

/**
 * Raised when a channel or broadcaster cannot be used.
 */
class BroadcastingException extends RuntimeException
{
}
