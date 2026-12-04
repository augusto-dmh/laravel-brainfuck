<?php

declare(strict_types=1);

namespace Laravel\Brainfuck;

use InvalidArgumentException;
use Stringable;

/**
 * "Brainfuck Blade" template compiler.
 *
 * Static chunks are compiled with Builder::echo; each placeholder compiles
 * to Builder::readValue, consuming one NUL-terminated value from input in
 * order of occurrence. `{{ name }}` HTML-escapes the value, `{!! name !!}`
 * passes it raw, `{{ $name }}` is an optional-$ alias, `@{{ ... }}` renders
 * a literal `{{ ... }}`. Compiled programs are cached per template string.
 *
 * Templates compile to Brainfuck; escaping happens before a value ever
 * enters the tape. There is no PHP template shortcut.
 */
final class Template
{
    private const IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    private readonly Machine $machine;

    /** @var array<string, array{program: Program, placeholders: list<array{key: string, escape: bool}>}> */
    private array $cache = [];

    public function __construct(?Machine $machine = null)
    {
        $this->machine = $machine ?? new Machine();
    }

    /** Compile a template to an immutable Brainfuck Program (cached by template string). */
    public function compile(string $template): Program
    {
        if (isset($this->cache[$template])) {
            return $this->cache[$template]['program'];
        }

        $builder = Builder::make();
        $placeholders = $this->scan($template, $builder);
        $program = $builder->program('template');

        $this->cache[$template] = ['program' => $program, 'placeholders' => $placeholders];

        return $program;
    }

    /**
     * Render a template with data. Values are consumed in order of
     * placeholder occurrence; repeats consume a value each time. Values are
     * looked up by key in $data, converted to string, checked for NUL, then
     * HTML-escaped ({{ }}) or passed raw ({!! !!}) before entering Brainfuck.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        $program = $this->compile($template);
        $placeholders = $this->cache[$template]['placeholders'];
        $values = [];

        foreach ($placeholders as $placeholder) {
            $key = $placeholder['key'];

            if (! array_key_exists($key, $data)) {
                throw new InvalidArgumentException("Missing template value for key: {$key}");
            }

            $string = $this->stringify($data[$key], $key);

            if (str_contains($string, "\0")) {
                throw new InvalidArgumentException("Template value for key '{$key}' must not contain a NUL byte");
            }

            $values[] = $placeholder['escape']
                ? htmlspecialchars($string, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                : $string;
        }

        $input = implode("\0", $values);

        return $this->machine->run($program->code(), $input);
    }

    /** Number of distinct template strings compiled and cached. */
    public function compiledCount(): int
    {
        return count($this->cache);
    }

    /**
     * Single pass over the template: emit static chunks via Builder::echo,
     * one Builder::readValue per placeholder.
     *
     * @return list<array{key: string, escape: bool}>
     */
    private function scan(string $template, Builder $builder): array
    {
        $placeholders = [];
        $buffer = '';
        $length = strlen($template);
        $i = 0;

        while ($i < $length) {
            // @{{ ... }} : literal "{{ ... }}", the @ is removed; not a placeholder.
            if (substr($template, $i, 3) === '@{{') {
                $end = strpos($template, '}}', $i + 3);

                if ($end !== false) {
                    $buffer .= '{{' . substr($template, $i + 3, $end - $i - 3) . '}}';
                    $i = $end + 2;

                    continue;
                }

                $buffer .= '@{{';
                $i += 3;

                continue;
            }

            // {{ name }} / {{ $name }} : HTML-escaped value.
            if (substr($template, $i, 2) === '{{') {
                $end = strpos($template, '}}', $i + 2);

                if ($end !== false) {
                    $key = $this->parseName(substr($template, $i + 2, $end - $i - 2));
                    $this->flush($builder, $buffer);
                    $builder->readValue();
                    $placeholders[] = ['key' => $key, 'escape' => true];
                    $i = $end + 2;

                    continue;
                }

                // Unclosed delimiter: literal text.
                $buffer .= '{{';
                $i += 2;

                continue;
            }

            // {!! name !!} : raw value.
            if (substr($template, $i, 3) === '{!!') {
                $end = strpos($template, '!!}', $i + 3);

                if ($end !== false) {
                    $key = $this->parseName(substr($template, $i + 3, $end - $i - 3));
                    $this->flush($builder, $buffer);
                    $builder->readValue();
                    $placeholders[] = ['key' => $key, 'escape' => false];
                    $i = $end + 3;

                    continue;
                }

                // Unclosed delimiter: literal text.
                $buffer .= '{!!';
                $i += 3;

                continue;
            }

            $buffer .= $template[$i];
            $i++;
        }

        $this->flush($builder, $buffer);

        return $placeholders;
    }

    private function flush(Builder $builder, string &$buffer): void
    {
        if ($buffer !== '') {
            $builder->echo($buffer);
            $buffer = '';
        }
    }

    /** Extract a placeholder key; optional leading `$`, surrounding whitespace allowed. */
    private function parseName(string $inner): string
    {
        $name = trim($inner);

        if ($name !== '' && $name[0] === '$') {
            $name = substr($name, 1);
        }

        if ($name === '' || preg_match(self::IDENTIFIER, $name) !== 1) {
            throw new InvalidArgumentException("Invalid template placeholder name: '{$inner}'");
        }

        return $name;
    }

    /** Convert a data value to string; reject arrays and non-Stringable objects. */
    private function stringify(mixed $value, string $key): string
    {
        if (is_string($value)) {
            return $value;
        }

        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if ($value instanceof Stringable) {
            return $value->__toString();
        }

        throw new InvalidArgumentException(
            "Template value for key '{$key}' must be scalar or Stringable, " . get_debug_type($value) . ' given'
        );
    }
}
