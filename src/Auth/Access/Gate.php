<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Access;

use Laravel\Brainfuck\Auth\AuthManager;
use Laravel\Brainfuck\Auth\Authenticatable;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Support\Str;

/**
 * Ability checks backed by closures or policy classes.
 */
final class Gate
{
    /** @var array<string, callable> */
    private array $abilities = [];

    /** @var array<class-string, class-string> */
    private array $policies = [];

    private ?Authenticatable $user = null;

    public function __construct(private readonly ?Application $application = null)
    {
    }

    public function define(string $ability, callable $callback): void
    {
        $this->abilities[$ability] = $callback;
    }

    /**
     * @param class-string $model
     * @param class-string $policy
     */
    public function policy(string $model, string $policy): void
    {
        $this->policies[$model] = $policy;
    }

    public function forUser(?Authenticatable $user): self
    {
        $clone = clone $this;
        $clone->user = $user;

        return $clone;
    }

    public function allows(string $ability, mixed ...$arguments): bool
    {
        $user = $this->user ?? $this->currentUser();

        return $this->allowsForUser($user, $ability, array_values($arguments));
    }

    /**
     * @param list<mixed> $arguments
     */
    public function allowsForUser(?Authenticatable $user, string $ability, array $arguments = []): bool
    {
        if ($user === null) {
            return false;
        }

        $arguments = $this->normalizeArguments($arguments);

        if (isset($this->abilities[$ability])) {
            return (bool) call_user_func($this->abilities[$ability], $user, ...$arguments);
        }

        [$policy, $method] = $this->resolvePolicy($ability, $arguments);

        if ($policy === null || $method === null) {
            return false;
        }

        return $this->callPolicy($policy, $method, $user, $arguments) ?? false;
    }

    public function denies(string $ability, mixed ...$arguments): bool
    {
        return ! $this->allows($ability, ...$arguments);
    }

    /**
     * @param list<string> $abilities
     */
    public function any(array $abilities, mixed ...$arguments): bool
    {
        foreach ($abilities as $ability) {
            if ($this->allows($ability, ...$arguments)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $abilities
     */
    public function none(array $abilities, mixed ...$arguments): bool
    {
        return ! $this->any($abilities, ...$arguments);
    }

    public function authorize(string $ability, mixed ...$arguments): void
    {
        if ($this->allows($ability, ...$arguments)) {
            return;
        }

        throw new AuthorizationException($ability, $arguments[0] ?? null);
    }

    public function forUserAuthorize(?Authenticatable $user, string $ability, mixed ...$arguments): void
    {
        if ($this->allowsForUser($user, $ability, array_values($arguments))) {
            return;
        }

        throw new AuthorizationException($ability, $arguments[0] ?? null);
    }

    /**
     * @param list<mixed> $arguments
     * @return list<mixed>
     */
    private function normalizeArguments(array $arguments): array
    {
        if (count($arguments) === 1 && is_array($arguments[0])) {
            return array_values($arguments[0]);
        }

        return $arguments;
    }

    /**
     * @param list<mixed> $arguments
     * @return array{0: class-string|null, 1: string|null}
     */
    private function resolvePolicy(string $ability, array $arguments): array
    {
        $subject = $arguments[0] ?? null;

        if (is_object($subject)) {
            $model = $subject::class;
        } elseif (is_string($subject) && class_exists($subject)) {
            $model = $subject;
        } else {
            return [null, null];
        }

        $policy = $this->policies[$model] ?? $this->guessPolicy($model);

        if ($policy === null || ! class_exists($policy)) {
            return [null, null];
        }

        return [$policy, $ability];
    }

    /**
     * @return class-string|null
     */
    private function guessPolicy(string $model): ?string
    {
        $candidate = 'App\\Policies\\'.Str::classBasename($model).'Policy';

        return class_exists($candidate) ? $candidate : null;
    }

    /**
     * @param class-string $policy
     * @param list<mixed> $arguments
     */
    private function callPolicy(string $policy, string $method, Authenticatable $user, array $arguments): ?bool
    {
        $instance = $this->application?->make($policy) ?? new $policy();

        if (! is_object($instance)) {
            return null;
        }

        if (is_callable([$instance, 'before'])) {
            $result = call_user_func([$instance, 'before'], $user, $method, ...$arguments);

            if (is_bool($result)) {
                return $result;
            }
        }

        if (! is_callable([$instance, $method])) {
            return null;
        }

        $result = call_user_func([$instance, $method], $user, ...$arguments);

        return is_bool($result) ? $result : (bool) $result;
    }

    private function currentUser(): ?Authenticatable
    {
        if ($this->application === null) {
            return null;
        }

        $manager = $this->application->make(AuthManager::class);

        return $manager instanceof AuthManager ? $manager->user() : null;
    }
}
