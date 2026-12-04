<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http\Client;

use RuntimeException;

/**
 * A connection-level failure before any HTTP response was received.
 */
class ConnectionException extends RuntimeException
{
}
