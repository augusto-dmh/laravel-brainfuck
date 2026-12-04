<?php

declare(strict_types=1);

namespace Laravel\Brainfuck;

use Closure;
use InvalidArgumentException;

/**
 * A compiled program: a PHP closure produced by {@see Compiler}.
 *
 * The closure only owns its own locals, so the program is reusable and every
 * run starts from a fresh, zeroed tape.
 */
final class CompiledProgram
{
    private readonly Closure $runner;

    public function __construct(
        private readonly string $phpSource,
        private readonly ?string $source = null,
    ) {
        $runner = eval('return ' . $phpSource . ';');

        if (! $runner instanceof Closure) {
            throw new InvalidArgumentException('Compiled Brainfuck source did not produce a closure.');
        }

        $this->runner = $runner;
    }

    /**
     * @throws Exception\TapeException
     * @throws Exception\StepLimitException
     */
    public function run(string $input = ''): string
    {
        return ($this->runner)($input);
    }

    public function phpSource(): string
    {
        return $this->phpSource;
    }

    public function source(): ?string
    {
        return $this->source;
    }
}
