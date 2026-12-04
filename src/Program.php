<?php

declare(strict_types=1);

namespace Laravel\Brainfuck;

use InvalidArgumentException;

final class Program
{
    public function __construct(
        private readonly string $code,
        private readonly string $name = 'program',
    ) {
    }

    public static function fromString(string $code, string $name = 'inline'): self
    {
        return new self($code, $name);
    }

    public static function fromFile(string $path): self
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException("Brainfuck program not found or unreadable: {$path}");
        }

        $code = file_get_contents($path);

        if ($code === false) {
            throw new InvalidArgumentException("Unable to read Brainfuck program: {$path}");
        }

        return new self($code, basename($path));
    }

    public function code(): string
    {
        return $this->code;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function __toString(): string
    {
        return $this->code;
    }
}
