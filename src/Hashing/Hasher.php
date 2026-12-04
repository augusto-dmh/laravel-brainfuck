<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Hashing;

use InvalidArgumentException;

/**
 * Password hashing backed by PHP's password_* API.
 */
final class Hasher
{
    /** @var 'bcrypt'|'argon2id' */
    private readonly string $algorithm;

    /** @var array<string, int> */
    private readonly array $options;

    /**
     * @param array<string, int> $options
     */
    public function __construct(string $algorithm = 'bcrypt', array $options = [])
    {
        $algorithm = strtolower($algorithm);

        if (! in_array($algorithm, ['bcrypt', 'argon2id'], true)) {
            throw new InvalidArgumentException("Unsupported hash algorithm [{$algorithm}].");
        }

        if ($algorithm === 'argon2id' && ! defined('PASSWORD_ARGON2ID')) {
            throw new InvalidArgumentException('Argon2id is not available in this PHP build.');
        }

        $this->algorithm = $algorithm;
        $this->options = $options;
    }

    public function make(string $value): string
    {
        return password_hash($value, $this->phpAlgorithm(), $this->options);
    }

    public function check(string $value, string $hash): bool
    {
        return password_verify($value, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->phpAlgorithm(), $this->options);
    }

    public function algorithm(): string
    {
        return $this->algorithm;
    }

    /**
     * @return string
     */
    private function phpAlgorithm(): string
    {
        return $this->algorithm === 'argon2id' ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }
}
