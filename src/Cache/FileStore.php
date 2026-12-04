<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Cache;

use Closure;
use RuntimeException;

/**
 * A filesystem cache. Keys are hashed, writes are atomic and increments take
 * an advisory lock so concurrent workers do not lose updates.
 */
final class FileStore implements Store
{
    private readonly string $directory;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param Closure(): int|null $clock
     */
    public function __construct(string $directory, ?Closure $clock = null)
    {
        $this->directory = rtrim($directory, '/\\');
        $this->clock = $clock ?? static fn (): int => time();

        if (! is_dir($this->directory) && ! @mkdir($this->directory, 0777, true) && ! is_dir($this->directory)) {
            throw new RuntimeException("Unable to create cache directory [{$this->directory}].");
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $item = $this->read($key);

        if ($item === null) {
            return $default;
        }

        return $item['value'];
    }

    public function put(string $key, mixed $value, ?int $seconds = null): bool
    {
        return $this->write($key, [
            'expires' => $seconds === null ? 0 : ($this->clock)() + $seconds,
            'value' => $value,
        ]);
    }

    public function has(string $key): bool
    {
        return $this->read($key) !== null;
    }

    public function forget(string $key): bool
    {
        $file = $this->path($key);

        return ! file_exists($file) || @unlink($file);
    }

    public function flush(): bool
    {
        $files = glob($this->directory.'/*.cache') ?: [];

        foreach ($files as $file) {
            @unlink($file);
        }

        return true;
    }

    public function increment(string $key, int $value = 1): int
    {
        $lock = fopen($this->path($key).'.lock', 'c');

        if ($lock === false) {
            throw new RuntimeException("Unable to lock cache key [{$key}].");
        }

        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException("Unable to lock cache key [{$key}].");
            }

            $item = $this->read($key);
            $current = $item['value'] ?? null;
            $next = (is_int($current) ? $current : (is_numeric($current) ? (int) $current : 0)) + $value;

            $this->write($key, [
                'expires' => $item['expires'] ?? 0,
                'value' => $next,
            ]);

            return $next;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
            @unlink($this->path($key).'.lock');
        }
    }

    public function decrement(string $key, int $value = 1): int
    {
        return $this->increment($key, -$value);
    }

    /**
     * @return array{expires: int, value: mixed}|null
     */
    private function read(string $key): ?array
    {
        $file = $this->path($key);

        if (! is_file($file)) {
            return null;
        }

        $contents = @file_get_contents($file);

        if ($contents === false) {
            return null;
        }

        $item = @unserialize($contents, ['allowed_classes' => true]);

        if (! is_array($item) || ! array_key_exists('expires', $item) || ! is_int($item['expires'])) {
            @unlink($file);

            return null;
        }

        if ($item['expires'] !== 0 && $item['expires'] <= ($this->clock)()) {
            @unlink($file);

            return null;
        }

        return [
            'expires' => $item['expires'],
            'value' => $item['value'] ?? null,
        ];
    }

    /**
     * @param array{expires: int, value: mixed} $item
     */
    private function write(string $key, array $item): bool
    {
        $file = $this->path($key);
        $temporary = $file.'.'.bin2hex(random_bytes(6)).'.tmp';
        $payload = serialize($item);

        if (@file_put_contents($temporary, $payload, LOCK_EX) === false) {
            throw new RuntimeException("Unable to write cache key [{$key}].");
        }

        if (! @rename($temporary, $file)) {
            @unlink($temporary);

            throw new RuntimeException("Unable to persist cache key [{$key}].");
        }

        return true;
    }

    private function path(string $key): string
    {
        if ($key === '') {
            throw new \InvalidArgumentException('A cache key may not be empty.');
        }

        return $this->directory.'/'.hash('sha256', $key).'.cache';
    }
}
