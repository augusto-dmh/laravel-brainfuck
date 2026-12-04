<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Cache;

use Laravel\Brainfuck\Foundation\Application;
use RuntimeException;

/**
 * Resolves configured cache stores into prefixed repositories.
 */
final class CacheManager
{
    /** @var array<string, Repository> */
    private array $repositories = [];

    public function __construct(private readonly Application $application)
    {
    }

    public function store(?string $name = null): Repository
    {
        $name ??= $this->defaultStore();

        if (isset($this->repositories[$name])) {
            return $this->repositories[$name];
        }

        return $this->repositories[$name] = new Repository(
            $this->createStore($name),
            $this->prefix(),
        );
    }

    public function driver(?string $name = null): Store
    {
        return $this->store($name)->getStore();
    }

    public function defaultStore(): string
    {
        $name = $this->application->config()->get('cache.default', 'file');

        return is_string($name) && $name !== '' ? $name : 'file';
    }

    public function forgetStore(?string $name = null): void
    {
        unset($this->repositories[$name ?? $this->defaultStore()]);
    }

    /**
     * Forward repository calls (get, put, remember, ...) to the default store.
     *
     * @param array<int, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->store()->{$method}(...$arguments);
    }

    private function createStore(string $name): Store
    {
        $config = $this->application->config()->get('cache.stores.'.$name);
        $config = is_array($config) ? $config : [];

        $driver = $config['driver'] ?? $name;

        return match ($driver) {
            'array' => new ArrayStore(),
            'file' => new FileStore($this->path($config)),
            'database' => new DatabaseStore(
                $this->application->db()->connection($this->string($config['connection'] ?? null)),
                $this->string($config['table'] ?? null) ?? 'cache',
            ),
            default => throw new RuntimeException("Unsupported cache driver [{$driver}]."),
        };
    }

    /**
     * @param array<string, mixed> $config
     */
    private function path(array $config): string
    {
        $path = $config['path'] ?? null;

        if (is_string($path) && $path !== '') {
            return $path;
        }

        return $this->application->basePath('storage/framework/cache');
    }

    private function prefix(): string
    {
        $prefix = $this->application->config()->get('cache.prefix', '');

        return is_string($prefix) ? $prefix : '';
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
