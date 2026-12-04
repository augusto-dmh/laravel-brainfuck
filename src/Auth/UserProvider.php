<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth;

/**
 * Resolves users from storage for the authentication guards.
 */
interface UserProvider
{
    public function retrieveById(int|string $id): ?Authenticatable;

    public function retrieveByToken(int|string $id, string $token): ?Authenticatable;

    public function updateRememberToken(Authenticatable $user, ?string $token): void;

    /**
     * @param array<string, mixed> $credentials
     */
    public function retrieveByCredentials(array $credentials): ?Authenticatable;

    /**
     * @param array<string, mixed> $credentials
     */
    public function validateCredentials(Authenticatable $user, array $credentials): bool;
}
