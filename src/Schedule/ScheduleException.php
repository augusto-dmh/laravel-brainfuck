<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Schedule;

use RuntimeException;

/**
 * Raised when the scheduler cannot run an event.
 */
class ScheduleException extends RuntimeException
{
}
