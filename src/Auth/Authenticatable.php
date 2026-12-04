<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth;

/**
 * The contract a model implements to be authenticated by the framework.
 */
interface Authenticatable
{
    public function getAuthIdentifierName(): string;

    public function getAuthIdentifier(): int|string;

    public function getAuthPassword(): string;

    public function getAuthPasswordName(): string;

    public function getRememberToken(): ?string;

    public function setRememberToken(?string $token): void;

    public function getRememberTokenName(): string;
}
