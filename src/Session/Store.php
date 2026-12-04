<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Session;

use Laravel\Brainfuck\Support\Arr;

/**
 * A session attribute bag with flash data, CSRF tokens and validation errors.
 */
final class Store
{
    public const CSRF_TOKEN = '_token';

    private const FLASH = '_flash';

    private const OLD_INPUT = '_old_input';

    private const ERRORS = 'errors';

    private ?string $previousId = null;

    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        private string $id,
        private array $attributes = [],
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function previousId(): ?string
    {
        return $this->previousId;
    }

    public function clearPreviousId(): void
    {
        $this->previousId = null;
    }

    /**
     * Rotate the identifier while keeping the attributes.
     */
    public function regenerate(bool $destroy = false): void
    {
        $this->previousId = $this->id;
        $this->id = self::generateId();

        if ($destroy) {
            $this->attributes = [];
            $this->regenerateToken();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->attributes;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->attributes, $key, $default);
    }

    public function has(string $key): bool
    {
        return Arr::has($this->attributes, $key);
    }

    public function missing(string $key): bool
    {
        return ! $this->has($key);
    }

    /**
     * @param array<string, mixed>|string $key
     */
    public function put(array|string $key, mixed $value = null): void
    {
        if (is_array($key)) {
            foreach ($key as $name => $item) {
                Arr::set($this->attributes, $name, $item);
            }

            return;
        }

        Arr::set($this->attributes, $key, $value);
    }

    public function forget(string ...$keys): void
    {
        foreach ($keys as $key) {
            Arr::forget($this->attributes, $key);
        }
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    public function flush(): void
    {
        $this->attributes = [];
    }

    /**
     * Clear the session and rotate its identifier.
     */
    public function invalidate(): void
    {
        $this->flush();
        $this->regenerate();
        $this->regenerateToken();
    }

    public function token(): string
    {
        $token = $this->get(self::CSRF_TOKEN);

        if (! is_string($token) || strlen($token) < 32) {
            $token = $this->regenerateToken();
        }

        return $token;
    }

    public function regenerateToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->put(self::CSRF_TOKEN, $token);

        return $token;
    }

    public function flash(string $key, mixed $value): void
    {
        $this->put($key, $value);

        $new = $this->flashNew();

        if (! in_array($key, $new, true)) {
            $new[] = $key;
        }

        $this->put(self::FLASH.'.new', $new);
    }

    public function reflash(): void
    {
        $this->put(self::FLASH.'.new', array_values(array_unique([...$this->flashNew(), ...$this->flashOld()])));
        $this->put(self::FLASH.'.old', []);
    }

    public function ageFlashData(): void
    {
        foreach ($this->flashOld() as $key) {
            Arr::forget($this->attributes, $key);
        }

        $this->put(self::FLASH.'.old', $this->flashNew());
        $this->put(self::FLASH.'.new', []);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function flashInput(array $input): void
    {
        $this->flash(self::OLD_INPUT, $input);
    }

    /**
     * @return array<string, mixed>
     */
    public function oldInput(): array
    {
        $input = $this->get(self::OLD_INPUT, []);

        if (! is_array($input)) {
            return [];
        }

        $values = [];

        foreach ($input as $key => $value) {
            if (is_string($key)) {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    public function flashErrors(array $errors): void
    {
        $this->flash(self::ERRORS, $errors);
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        $errors = $this->get(self::ERRORS, []);

        if (! is_array($errors)) {
            return [];
        }

        $result = [];

        foreach ($errors as $field => $messages) {
            if (! is_string($field) || ! is_array($messages)) {
                continue;
            }

            $lines = [];

            foreach ($messages as $message) {
                if (is_string($message)) {
                    $lines[] = $message;
                }
            }

            $result[$field] = $lines;
        }

        return $result;
    }

    public function firstError(string $field): ?string
    {
        return $this->errors()[$field][0] ?? null;
    }

    /**
     * @return list<string>
     */
    private function flashNew(): array
    {
        return $this->flashList('new');
    }

    /**
     * @return list<string>
     */
    private function flashOld(): array
    {
        return $this->flashList('old');
    }

    /**
     * @return list<string>
     */
    private function flashList(string $key): array
    {
        $value = $this->get(self::FLASH.'.'.$key, []);

        if (! is_array($value)) {
            return [];
        }

        $list = [];

        foreach ($value as $item) {
            if (is_string($item)) {
                $list[] = $item;
            }
        }

        return $list;
    }

    private static function generateId(): string
    {
        return bin2hex(random_bytes(20));
    }
}
