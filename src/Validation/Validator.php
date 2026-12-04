<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Validation;

use DateTimeImmutable;
use Exception;
use InvalidArgumentException;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\UploadedFile;
use Laravel\Brainfuck\Support\Arr;
use RuntimeException;

/**
 * A rule-based validator with bound database checks.
 */
final class Validator
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    private bool $ran = false;

    /**
     * @param array<string, mixed> $data
     * @param array<string, string|list<string>> $rules
     * @param array<string, string> $messages
     */
    public function __construct(
        private readonly array $data,
        private readonly array $rules,
        private readonly array $messages = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string|list<string>> $rules
     * @param array<string, string> $messages
     */
    public static function make(array $data, array $rules, array $messages = []): self
    {
        return new self($data, $rules, $messages);
    }

    public function passes(): bool
    {
        $this->ensureRan();

        return $this->errors === [];
    }

    public function fails(): bool
    {
        return ! $this->passes();
    }

    /**
     * @return array<string, mixed>
     */
    public function validate(): array
    {
        if ($this->fails()) {
            throw new ValidationException($this->errors, $this->data);
        }

        return $this->validated();
    }

    /**
     * @return array<string, mixed>
     */
    public function validated(): array
    {
        $values = [];

        foreach (array_keys($this->rules) as $field) {
            if (Arr::has($this->data, $field)) {
                $values[$field] = Arr::get($this->data, $field);
            }
        }

        return $values;
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        $this->ensureRan();

        return $this->errors;
    }

    public function first(string $field): ?string
    {
        $this->ensureRan();

        return $this->errors[$field][0] ?? null;
    }

    public function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }

    private function ensureRan(): void
    {
        if (! $this->ran) {
            $this->run();
            $this->ran = true;
        }
    }

    private function run(): void
    {
        foreach ($this->rules as $field => $definition) {
            $rules = $this->rulesFor($definition);

            if (in_array('sometimes', $rules, true) && ! Arr::has($this->data, $field)) {
                continue;
            }

            $value = Arr::get($this->data, $field);
            $present = Arr::has($this->data, $field);
            $empty = ! $present || $value === null || $value === '';

            if (in_array('required', $rules, true) && $empty) {
                $this->addError($field, $this->message($field, 'required', []));
                continue;
            }

            if ($empty) {
                continue;
            }

            $numeric = in_array('numeric', $rules, true) || in_array('integer', $rules, true);

            foreach ($rules as $rule) {
                if (in_array($rule, ['required', 'nullable', 'sometimes'], true)) {
                    continue;
                }

                [$name, $parameter] = $this->parseRule($rule);

                if ($this->passesRule($name, $value, $parameter, $field, $numeric)) {
                    continue;
                }

                $this->addError($field, $this->message($field, $name, $this->parameterMap($parameter)));

                break;
            }
        }
    }

    private function passesRule(string $name, mixed $value, ?string $parameter, string $field, bool $numeric): bool
    {
        return match ($name) {
            'string' => is_string($value),
            'integer' => filter_var($value, FILTER_VALIDATE_INT) !== false,
            'numeric' => is_numeric($value),
            'boolean' => in_array($value, [true, false, 0, 1, '0', '1'], true),
            'accepted' => in_array($value, [true, 1, '1', 'yes', 'on', 'true'], true),
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'url' => is_string($value) && filter_var($value, FILTER_VALIDATE_URL) !== false,
            'ip' => is_string($value) && filter_var($value, FILTER_VALIDATE_IP) !== false,
            'date' => $this->isDate($value),
            'array' => is_array($value),
            'json' => is_string($value) && json_decode($value) !== null && json_last_error() === JSON_ERROR_NONE,
            'alpha' => is_string($value) && preg_match('/^[\pL]+$/u', $value) === 1,
            'alpha_dash' => is_string($value) && preg_match('/^[\pL\pN_-]+$/u', $value) === 1,
            'alpha_num' => is_string($value) && preg_match('/^[\pL\pN]+$/u', $value) === 1,
            'uuid' => is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value) === 1,
            'min' => $parameter !== null && $this->compareSize($value, $parameter, 'min', $numeric),
            'max' => $parameter !== null && $this->compareSize($value, $parameter, 'max', $numeric),
            'size' => $parameter !== null && $this->compareSize($value, $parameter, '=', $numeric),
            'between' => $parameter !== null && $this->between($value, $parameter, $numeric),
            'confirmed' => $value === Arr::get($this->data, $field.'_confirmation'),
            'same' => $parameter !== null && $value === Arr::get($this->data, $parameter),
            'different' => $parameter !== null && $value !== Arr::get($this->data, $parameter),
            'in' => $parameter !== null && in_array((string) $value, $this->list($parameter), true),
            'not_in' => $parameter !== null && ! in_array((string) $value, $this->list($parameter), true),
            'regex' => $parameter !== null && $this->matchesRegex($value, $parameter),
            'unique' => $parameter !== null && $this->unique($value, $parameter),
            'exists' => $parameter !== null && $this->exists($value, $parameter),
            'file' => $value instanceof UploadedFile && $value->isValid(),
            'image' => $value instanceof UploadedFile && $value->isValid() && str_starts_with($value->mimeType(), 'image/'),
            'mimes' => $parameter !== null && $this->hasMime($value, $parameter),
            default => throw new InvalidArgumentException("Unsupported validation rule [{$name}]."),
        };
    }

    private function compareSize(mixed $value, string $parameter, string $mode, bool $numeric): bool
    {
        if (! is_numeric($parameter)) {
            return false;
        }

        $limit = (float) $parameter;
        $actual = $this->measure($value, $numeric);

        if ($actual === null) {
            return false;
        }

        return match ($mode) {
            'min' => $actual >= $limit,
            'max' => $actual <= $limit,
            default => $actual === $limit,
        };
    }

    private function between(mixed $value, string $parameter, bool $numeric): bool
    {
        $parts = explode(',', $parameter);

        if (count($parts) !== 2 || ! is_numeric($parts[0]) || ! is_numeric($parts[1])) {
            return false;
        }

        $actual = $this->measure($value, $numeric);

        return $actual !== null && $actual >= (float) $parts[0] && $actual <= (float) $parts[1];
    }

    private function measure(mixed $value, bool $numeric): ?float
    {
        if ($value instanceof UploadedFile) {
            return $value->getSize() / 1024;
        }

        if ($numeric) {
            return is_numeric($value) ? (float) $value : null;
        }

        if (is_array($value)) {
            return (float) count($value);
        }

        if (is_string($value)) {
            return (float) (function_exists('mb_strlen') ? mb_strlen($value) : strlen($value));
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        return null;
    }

    private function matchesRegex(mixed $value, string $pattern): bool
    {
        if (! is_string($value)) {
            return false;
        }

        $result = @preg_match($pattern, $value);

        return $result === 1;
    }

    private function unique(mixed $value, string $parameter): bool
    {
        $parts = explode(',', $parameter);
        $table = $parts[0];
        $column = $parts[1] ?? '';

        if ($table === '' || $column === '') {
            throw new InvalidArgumentException('The unique rule requires a table and a column.');
        }

        $query = $this->connection()->table($table)->where($column, $value);

        $except = $parts[2] ?? '';
        $idColumn = $parts[3] ?? 'id';

        if ($except !== '') {
            $query->where($idColumn, '!=', $except);
        }

        return $query->count() === 0;
    }

    private function exists(mixed $value, string $parameter): bool
    {
        $parts = explode(',', $parameter);
        $table = $parts[0];
        $column = $parts[1] ?? '';

        if ($table === '' || $column === '') {
            throw new InvalidArgumentException('The exists rule requires a table and a column.');
        }

        return $this->connection()->table($table)->where($column, $value)->exists();
    }

    private function hasMime(mixed $value, string $parameter): bool
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return false;
        }

        $extension = $value->extension();
        $allowed = array_map(
            static fn (string $item): string => strtolower(trim($item)),
            explode(',', $parameter),
        );

        return $extension !== '' && in_array($extension, $allowed, true);
    }

    private function connection(): \Laravel\Brainfuck\Database\Connection
    {
        $application = Application::instance();

        if ($application === null) {
            throw new RuntimeException('Database validation requires a bootstrapped application.');
        }

        return $application->db()->connection();
    }

    /**
     * @param  string|array<array-key, mixed>  $definition
     * @return list<string>
     */
    private function rulesFor(string|array $definition): array
    {
        if (is_string($definition)) {
            $rules = [];

            foreach (explode('|', $definition) as $rule) {
                $rule = trim($rule);

                if ($rule !== '') {
                    $rules[] = $rule;
                }
            }

            return $rules;
        }

        $rules = [];

        foreach ($definition as $rule) {
            if (is_string($rule) && $rule !== '') {
                $rules[] = $rule;
            }
        }

        return $rules;
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    private function parseRule(string $rule): array
    {
        $position = strpos($rule, ':');

        if ($position === false) {
            return [$rule, null];
        }

        return [substr($rule, 0, $position), substr($rule, $position + 1)];
    }

    /**
     * @return list<string>
     */
    private function list(string $parameter): array
    {
        $items = [];

        foreach (explode(',', $parameter) as $item) {
            $items[] = trim($item);
        }

        return $items;
    }

    /**
     * @return array<string, string>
     */
    private function parameterMap(?string $parameter): array
    {
        if ($parameter === null) {
            return [];
        }

        $parts = explode(',', $parameter);
        $map = ['value' => $parameter, 'min' => $parts[0], 'max' => $parts[0]];

        if (count($parts) > 1) {
            $map['max'] = $parts[1];
            $map['other'] = $parts[1];
        }

        return $map;
    }

    /**
     * @param array<string, string> $parameters
     */
    private function message(string $field, string $rule, array $parameters): string
    {
        $attribute = str_replace(['_', '.'], ' ', $field);

        $template = $this->messages[$field.'.'.$rule]
            ?? $this->messages[$rule]
            ?? $this->defaultMessage($rule);

        $replacements = [
            ':attribute' => $attribute,
            ':min' => $parameters['min'] ?? '',
            ':max' => $parameters['max'] ?? '',
            ':size' => $parameters['value'] ?? '',
            ':value' => $parameters['value'] ?? '',
            ':other' => $parameters['other'] ?? '',
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    private function defaultMessage(string $rule): string
    {
        return match ($rule) {
            'required' => 'The :attribute field is required.',
            'string' => 'The :attribute field must be a string.',
            'integer' => 'The :attribute field must be an integer.',
            'numeric' => 'The :attribute field must be a number.',
            'boolean' => 'The :attribute field must be true or false.',
            'accepted' => 'The :attribute field must be accepted.',
            'email' => 'The :attribute field must be a valid email address.',
            'url' => 'The :attribute field must be a valid URL.',
            'ip' => 'The :attribute field must be a valid IP address.',
            'date' => 'The :attribute field must be a valid date.',
            'array' => 'The :attribute field must be an array.',
            'json' => 'The :attribute field must be a valid JSON string.',
            'alpha' => 'The :attribute field may only contain letters.',
            'alpha_dash' => 'The :attribute field may only contain letters, numbers, dashes and underscores.',
            'alpha_num' => 'The :attribute field may only contain letters and numbers.',
            'uuid' => 'The :attribute field must be a valid UUID.',
            'min' => 'The :attribute field must be at least :min.',
            'max' => 'The :attribute field may not be greater than :max.',
            'size' => 'The :attribute field must be :size characters.',
            'between' => 'The :attribute field must be between :min and :max.',
            'confirmed' => 'The :attribute confirmation does not match.',
            'same' => 'The :attribute and :other must match.',
            'different' => 'The :attribute and :other must be different.',
            'in' => 'The selected :attribute is invalid.',
            'not_in' => 'The selected :attribute is invalid.',
            'regex' => 'The :attribute field format is invalid.',
            'unique' => 'The :attribute has already been taken.',
            'exists' => 'The selected :attribute is invalid.',
            'file' => 'The :attribute must be a valid uploaded file.',
            'image' => 'The :attribute must be an image.',
            'mimes' => 'The :attribute must be a file of type: :value.',
            default => 'The :attribute field is invalid.',
        };
    }

    private function isDate(mixed $value): bool
    {
        if (! is_string($value) || $value === '') {
            return false;
        }

        try {
            new DateTimeImmutable($value);

            return true;
        } catch (Exception) {
            return false;
        }
    }
}
