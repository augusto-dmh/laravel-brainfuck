<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Events;

use RuntimeException;

/**
 * Raised when an event listener cannot be invoked.
 */
class EventException extends RuntimeException
{
}
