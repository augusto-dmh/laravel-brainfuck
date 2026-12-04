<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Passwords;

/**
 * Stores password reset tokens. Implementations must never keep the plain
 * token: only a hash of it belongs in persistent storage.
 */
interface TokenRepository
{
    /**
     * Create a fresh token for the email and return the plain token.
     */
    public function create(string $email): string;

    public function exists(string $email, string $token): bool;

    public function delete(string $email): void;

    /**
     * Whether a token was created for the email inside the throttle window.
     */
    public function recentlyCreated(string $email): bool;

    /**
     * Remove tokens created before the given Unix timestamp.
     */
    public function purge(int $before): void;
}
