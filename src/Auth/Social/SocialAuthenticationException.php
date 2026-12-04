<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Social;

use RuntimeException;

/**
 * Raised when a provider cannot authenticate or is not configured.
 */
class SocialAuthenticationException extends RuntimeException
{
}
