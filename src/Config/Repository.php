<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Config;

use ArrayAccess;
use RuntimeException;

/**
 * Dot-notation configuration repository.
 *
 * @implements ArrayAccess<array-key, mixed>
 */
final class Repository implements ArrayAccess
{
    /** @param array<string, mixed> $items */
    public function __construct(private array $items = [])
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $target = $this->items;

        foreach ($segments as $segment) {
            if (! is_array($target) || ! array_key_exists($segment, $target)) {
                return $default;
            }

            $target = $target[$segment];
        }

        return $target;
    }

    public function set(string $key, mixed $value): void
    {
        $segments = explode('.', $key);
        $target = &$this->items;

        foreach ($segments as $segment) {
            if (! isset($target[$segment]) || ! is_array($target[$segment])) {
                $target[$segment] = [];
            }

            $target = &$target[$segment];
        }

        $target = $value;
    }

    public function has(string $key): bool
    {
        $segments = explode('.', $key);
        $target = $this->items;

        foreach ($segments as $segment) {
            if (! is_array($target) || ! array_key_exists($segment, $target)) {
                return false;
            }

            $target = $target[$segment];
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->items;
    }

    /** Load every `*.php` file in a directory, keyed by file name. */
    public function load(string $directory): void
    {
        $files = glob(rtrim($directory, '/\\').'/*.php');

        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            $values = require $file;

            if (! is_array($values)) {
                throw new RuntimeException("Config file [{$file}] must return an array.");
            }

            /** @var array<string, mixed> $values */
            $this->items[basename($file, '.php')] = $values;
        }
    }

    public function offsetExists(mixed $offset): bool
    {
        return is_string($offset) && $this->has($offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return is_string($offset) ? $this->get($offset) : null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (is_string($offset)) {
            $this->set($offset, $value);
        }
    }

    public function offsetUnset(mixed $offset): void
    {
        if (! is_string($offset)) {
            return;
        }

        $segments = explode('.', $offset);
        $target = &$this->items;
        $last = array_pop($segments);

        foreach ($segments as $segment) {
            if (! isset($target[$segment]) || ! is_array($target[$segment])) {
                return;
            }

            $target = &$target[$segment];
        }

        unset($target[$last]);
    }
}
