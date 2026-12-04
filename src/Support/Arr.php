<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support;

/**
 * Dot-notation helpers for nested arrays.
 */
final class Arr
{
    /**
     * @param  array<array-key, mixed>  $array
     */
    public static function get(array $array, string|int|null $key, mixed $default = null): mixed
    {
        if ($key === null) {
            return $array;
        }

        if (array_key_exists($key, $array)) {
            return $array[$key];
        }

        $segments = explode('.', (string) $key);
        $current = $array;

        foreach ($segments as $segment) {
            if (! is_array($current) || ! array_key_exists($segment, $current)) {
                return $default;
            }

            $current = $current[$segment];
        }

        return $current;
    }

    /**
     * @param  array<array-key, mixed>  $array
     */
    public static function has(array $array, string|int $key): bool
    {
        if (array_key_exists($key, $array)) {
            return true;
        }

        $current = $array;

        foreach (explode('.', (string) $key) as $segment) {
            if (! is_array($current) || ! array_key_exists($segment, $current)) {
                return false;
            }

            $current = $current[$segment];
        }

        return true;
    }

    /**
     * @param  array<array-key, mixed>  $array
     */
    public static function set(array &$array, string $key, mixed $value): void
    {
        $segments = explode('.', $key);
        $current = &$array;

        foreach ($segments as $index => $segment) {
            if ($index === count($segments) - 1) {
                $current[$segment] = $value;

                return;
            }

            if (! isset($current[$segment]) || ! is_array($current[$segment])) {
                $current[$segment] = [];
            }

            $current = &$current[$segment];
        }
    }

    /**
     * @param  array<array-key, mixed>  $array
     */
    public static function forget(array &$array, string $key): void
    {
        $segments = explode('.', $key);
        $last = array_pop($segments);
        $current = &$array;

        foreach ($segments as $segment) {
            if (! isset($current[$segment]) || ! is_array($current[$segment])) {
                return;
            }

            $current = &$current[$segment];
        }

        unset($current[$last]);
    }

    /**
     * @param  array<array-key, mixed>  $array
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public static function only(array $array, array $keys): array
    {
        $result = [];

        foreach ($keys as $key) {
            if (self::has($array, $key)) {
                $result[$key] = self::get($array, $key);
            }
        }

        return $result;
    }
}
