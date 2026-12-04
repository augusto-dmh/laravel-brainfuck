<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth;

use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\ModelQuery;
use Laravel\Brainfuck\Hashing\Hasher;

/**
 * Retrieves users through the model layer.
 */
final class EloquentUserProvider implements UserProvider
{
    public function __construct(
        private readonly Model&Authenticatable $model,
        private readonly Hasher $hasher,
    ) {
    }

    public function retrieveById(int|string $id): ?Authenticatable
    {
        $user = $this->model->newQuery()
            ->where($this->model->getAuthIdentifierName(), $id)
            ->first();

        return $user instanceof Authenticatable ? $user : null;
    }

    public function retrieveByToken(int|string $id, string $token): ?Authenticatable
    {
        $user = $this->retrieveById($id);

        if ($user === null) {
            return null;
        }

        $stored = $user->getRememberToken();

        if ($stored === null || $stored === '') {
            return null;
        }

        return hash_equals($stored, hash('sha256', $token)) ? $user : null;
    }

    public function updateRememberToken(Authenticatable $user, ?string $token): void
    {
        $user->setRememberToken($token === null ? null : hash('sha256', $token));

        if ($user instanceof Model) {
            $user->save();
        }
    }

    /**
     * @param array<string, mixed> $credentials
     */
    public function retrieveByCredentials(array $credentials): ?Authenticatable
    {
        $query = $this->model->newQuery();
        $matched = false;

        foreach ($credentials as $key => $value) {
            if ($key === $this->model->getAuthPasswordName() || $key === 'remember') {
                continue;
            }

            if (! is_scalar($value) && $value !== null) {
                continue;
            }

            $query->where($key, $value);
            $matched = true;
        }

        if (! $matched) {
            return null;
        }

        return $this->firstUser($query);
    }

    /**
     * @param array<string, mixed> $credentials
     */
    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        $password = $credentials[$user->getAuthPasswordName()] ?? null;

        if (! is_string($password) || ! $this->hasher->check($password, $user->getAuthPassword())) {
            return false;
        }

        if ($user instanceof Model && $this->hasher->needsRehash($user->getAuthPassword())) {
            $user->setAttribute($user->getAuthPasswordName(), $this->hasher->make($password));
            $user->save();
        }

        return true;
    }

    private function firstUser(ModelQuery $query): ?Authenticatable
    {
        $user = $query->first();

        return $user instanceof Authenticatable ? $user : null;
    }
}
