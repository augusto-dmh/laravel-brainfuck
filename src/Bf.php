<?php

declare(strict_types=1);

namespace Laravel\Brainfuck;

/**
 * The friendly face of the framework. If you know Laravel, you already
 * know your way around. If you know Brainfuck, you already know why not.
 */
final class Bf
{
    public static function make(): Builder
    {
        return Builder::make();
    }

    public static function run(string|Program $program, string $input = ''): string
    {
        return (new Machine())->run(self::code($program), $input);
    }

    public static function compile(string|Program $program): CompiledProgram
    {
        return (new Compiler())->compile(self::code($program));
    }

    public static function program(string $code, string $name = 'inline'): Program
    {
        return Program::fromString($code, $name);
    }

    public static function echo(string $text): Program
    {
        return Builder::make()->echo($text)->program('echo');
    }

    public static function cat(): Program
    {
        return Builder::make()->cat()->program('cat');
    }

    public static function template(?Machine $machine = null): Template
    {
        return new Template($machine);
    }

    /** @param array<string, scalar|\Stringable|null> $data */
    public static function render(string $template, array $data = []): string
    {
        return self::template()->render($template, $data);
    }

    private static function code(string|Program $program): string
    {
        return $program instanceof Program ? $program->code() : $program;
    }
}
