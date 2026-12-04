<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

/**
 * A job ran longer than its timeout.
 */
final class TimeoutException extends QueueException
{
}
