<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support;

/**
 * Tiny string helpers used by model and generator conventions.
 */
final class Str
{
    private static int $orderedMilliseconds = 0;

    private static int $orderedSequence = 0;

    public static function snake(string $value): string
    {
        $value = preg_replace('/(.)(?=[A-Z])/u', '$1_', $value) ?? $value;
        $value = str_replace(['-', ' '], '_', $value);

        return strtolower($value);
    }

    public static function studly(string $value): string
    {
        $value = str_replace(['-', '_'], ' ', $value);
        $value = ucwords($value);

        return str_replace(' ', '', $value);
    }

    public static function camel(string $value): string
    {
        return lcfirst(self::studly($value));
    }

    public static function plural(string $value): string
    {
        $lower = strtolower($value);

        if (in_array($lower, ['sheep', 'fish', 'deer', 'series', 'species'], true)) {
            return $value;
        }

        if (preg_match('/[^aeiou]y$/i', $value) === 1) {
            return substr($value, 0, -1).'ies';
        }

        if (preg_match('/(s|x|z|ch|sh)$/i', $value) === 1) {
            return $value.'es';
        }

        return $value.'s';
    }

    public static function classBasename(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? $class : substr($class, $position + 1);
    }

    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * A UUIDv7 whose textual form sorts in creation order: 48 timestamp bits,
     * 12 sequence bits for jobs created in the same millisecond, then random
     * data. Queues use it for first-in, first-out ordering on every driver.
     */
    public static function orderedUuid(): string
    {
        $milliseconds = (int) floor(microtime(true) * 1000);

        if ($milliseconds < self::$orderedMilliseconds) {
            $milliseconds = self::$orderedMilliseconds;
        }

        if ($milliseconds === self::$orderedMilliseconds) {
            self::$orderedSequence++;

            if (self::$orderedSequence > 0x0FFF) {
                self::$orderedSequence = 0;
                $milliseconds = self::$orderedMilliseconds + 1;
            }
        } else {
            self::$orderedSequence = 0;
        }

        self::$orderedMilliseconds = $milliseconds;

        $bytes = substr(pack('J', $milliseconds), 2, 6).random_bytes(10);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x70);
        $bytes[7] = chr(self::$orderedSequence & 0xff);
        $bytes[6] = chr((ord($bytes[6]) & 0xf0) | ((self::$orderedSequence >> 8) & 0x0f));
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
