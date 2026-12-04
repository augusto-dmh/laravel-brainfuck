<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Cache;

use Closure;

/**
 * An in-process cache, useful for tests and single-request work.
 */
final class ArrayStore implements Store
{
    /** @var array<string, array{value: mixed, expires: int|null}> */
    private array $items = [];

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param Closure(): int|null $clock
     */
    public function __construct(?Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (! isset($this->items[$key])) {
            return $default;
        }

        $item = $this->items[$key];

        if ($item['expires'] !== null && $item['expires'] <= ($this->clock)()) {
            unset($this->items[$key]);

            return $default;
        }

        return $item['value'];
    }

    public function put(string $key, mixed $value, ?int $seconds = null): bool
    {
        $this->items[$key] = [
            'value' => $value,
            'expires' => $seconds === null ? null : ($this->clock)() + $seconds,
        ];

        return true;
    }

    public function has(string $key): bool
    {
        $missing = new \stdClass();

        return $this->get($key, $missing) !== $missing;
    }

    public function forget(string $key): bool
    {
        unset($this->items[$key]);

        return true;
    }

    public function flush(): bool
    {
        $this->items = [];

        return true;
    }

    public function increment(string $key, int $value = 1): int
    {
        $current = $this->get($key);
        $next = (is_int($current) ? $current : (is_numeric($current) ? (int) $current : 0)) + $value;

        $this->items[$key] = [
            'value' => $next,
            'expires' => $this->items[$key]['expires'] ?? null,
        ];

        return $next;
    }

    public function decrement(string $key, int $value = 1): int
    {
        return $this->increment($key, -$value);
    }
}
