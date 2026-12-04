<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Passwords;

use Closure;
use Laravel\Brainfuck\Database\Connection;

/**
 * Stores reset and verification tokens in a database table, keyed by email.
 * Rows hold a SHA-256 hash; the plain token only exists in the email.
 */
final class DatabaseTokenRepository implements TokenRepository
{
    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param Closure(): int|null $clock
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly string $table = 'password_reset_tokens',
        private readonly int $expireMinutes = 60,
        private readonly int $throttleSeconds = 60,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function create(string $email): string
    {
        $this->delete($email);

        $token = bin2hex(random_bytes(32));

        $this->connection->table($this->table)->insert([
            'email' => $email,
            'token' => hash('sha256', $token),
            'created_at' => ($this->clock)(),
        ]);

        return $token;
    }

    public function exists(string $email, string $token): bool
    {
        if ($token === '') {
            return false;
        }

        $row = $this->connection->table($this->table)->where('email', $email)->first();

        if ($row === null) {
            return false;
        }

        $createdAt = $row['created_at'] ?? null;
        $createdAt = is_numeric($createdAt) ? (int) $createdAt : 0;

        if ($createdAt + ($this->expireMinutes * 60) < ($this->clock)()) {
            $this->delete($email);

            return false;
        }

        $stored = $row['token'] ?? null;

        return is_string($stored) && hash_equals($stored, hash('sha256', $token));
    }

    public function delete(string $email): void
    {
        $this->connection->table($this->table)->where('email', $email)->delete();
    }

    public function purge(int $before): void
    {
        $this->connection->table($this->table)->where('created_at', '<', $before)->delete();
    }

    public function recentlyCreated(string $email): bool
    {
        if ($this->throttleSeconds <= 0) {
            return false;
        }

        $row = $this->connection->table($this->table)->where('email', $email)->first();

        if ($row === null) {
            return false;
        }

        $createdAt = $row['created_at'] ?? null;
        $createdAt = is_numeric($createdAt) ? (int) $createdAt : 0;

        return $createdAt > ($this->clock)() - $this->throttleSeconds;
    }
}
