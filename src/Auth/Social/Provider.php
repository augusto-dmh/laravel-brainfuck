<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Social;

/**
 * An OAuth 2.0 provider driver.
 */
interface Provider
{
    public function name(): string;

    public function configured(): bool;

    public function redirectUrl(string $state = ''): string;

    public function userFromCode(string $code): SocialUser;

    public function userFromToken(string $token): SocialUser;
}
