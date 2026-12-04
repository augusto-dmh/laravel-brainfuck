<?php

declare(strict_types=1);

namespace Laravel\Brainfuck;

use InvalidArgumentException;

/**
 * Fluent Brainfuck emitter.
 *
 * Appends raw or generated commands to an in-memory program while tracking
 * the current cell value whenever it is known, so consecutive echo() calls
 * emit the shortest possible +/- runs. The builder never validates tape
 * bounds or bracket pairing; that is the runtime's job.
 */
final class Builder
{
    private const CELL_MODULUS = 256;
    private const COMMANDS = '+-,.[]<>';
    private const CLEAR_LOOP = '[-]';
    private const READ_VALUE = ',[.,]';

    private string $code = '';

    /** Known current cell value (0..255), or null when unknown. */
    private ?int $value = null;

    public static function make(): self
    {
        return new self();
    }

    /** Append arbitrary raw Brainfuck text. */
    public function raw(string $code): self
    {
        $this->code .= $code;
        $this->applyRawTracking($code);

        return $this;
    }

    /** Add a signed delta to the current cell, emitting the shortest +/- run. */
    public function add(int $delta): self
    {
        $this->code .= self::emitShift($delta);

        if ($this->value !== null) {
            $this->value = self::wrap($this->value + $delta);
        }

        return $this;
    }

    /** Move the data pointer; negative = left. Keeps the known cell value. */
    public function move(int $offset): self
    {
        if ($offset > 0) {
            $this->code .= str_repeat('>', $offset);
        } elseif ($offset < 0) {
            $this->code .= str_repeat('<', -$offset);
        }

        return $this;
    }

    public function right(int $n = 1): self
    {
        return $this->move($n);
    }

    public function left(int $n = 1): self
    {
        return $this->move(-$n);
    }

    /** Emit "." $times times. */
    public function output(int $times = 1): self
    {
        if ($times < 0) {
            throw new InvalidArgumentException('output() count must not be negative');
        }

        if ($times > 0) {
            $this->code .= str_repeat('.', $times);
        }

        return $this;
    }

    /** Emit "," $times times. Makes the cell value unknown. */
    public function input(int $times = 1): self
    {
        if ($times < 0) {
            throw new InvalidArgumentException('input() count must not be negative');
        }

        if ($times > 0) {
            $this->code .= str_repeat(',', $times);
            $this->value = null;
        }

        return $this;
    }

    /** Emit [-]; current cell becomes known 0. */
    public function clear(): self
    {
        $this->code .= self::CLEAR_LOOP;
        $this->value = 0;

        return $this;
    }

    /**
     * Emit the optimal +/- sequence so each byte of $text is produced in
     * order, starting from the current known value, emitting one output
     * command per byte. If the current value is unknown, emit [-] first.
     * UTF-8 text is emitted byte by byte.
     */
    public function echo(string $text): self
    {
        $length = strlen($text);

        for ($i = 0; $i < $length; $i++) {
            $target = ord($text[$i]);

            if ($this->value === null) {
                $this->code .= self::CLEAR_LOOP;
                $this->value = 0;
            }

            $this->code .= self::emitShift($target - $this->value);
            $this->value = $target;
            $this->code .= '.';
        }

        return $this;
    }

    /**
     * Emit ,[.,] : echo one NUL-terminated input value in place. Reads bytes
     * until a NUL byte or EOF; the current cell ends at known 0.
     */
    public function readValue(): self
    {
        $this->code .= self::READ_VALUE;
        $this->value = 0;

        return $this;
    }

    /** Emit ,[.,] : echo input until a NUL byte (EOF = NUL); cell ends at known 0. */
    public function cat(): self
    {
        $this->code .= self::READ_VALUE;
        $this->value = 0;

        return $this;
    }

    /** Emit [ body ]. Makes the cell value unknown. */
    public function loop(string $body): self
    {
        $this->code .= '[' . $body . ']';
        $this->value = null;

        return $this;
    }

    /** The accumulated Brainfuck source. */
    public function code(): string
    {
        return $this->code;
    }

    /** Snapshot the accumulated source as an immutable Program. */
    public function program(string $name = 'builder'): Program
    {
        return new Program($this->code, $name);
    }

    /** Shortest +/- run producing the given signed shift on an 8-bit wrapping cell. */
    private static function emitShift(int $delta): string
    {
        $effective = $delta % self::CELL_MODULUS;

        if ($effective < 0) {
            $effective += self::CELL_MODULUS;
        }

        if ($effective === 0) {
            return '';
        }

        // A shift of $effective is identical to a shift of -(256 - $effective); pick the shorter run.
        if ($effective <= intdiv(self::CELL_MODULUS, 2)) {
            return str_repeat('+', $effective);
        }

        return str_repeat('-', self::CELL_MODULUS - $effective);
    }

    /** Wrap an integer into an unsigned 8-bit cell value. */
    private static function wrap(int $value): int
    {
        $wrapped = $value % self::CELL_MODULUS;

        return $wrapped < 0 ? $wrapped + self::CELL_MODULUS : $wrapped;
    }

    /**
     * Update known-value tracking for raw emitted code. Comment-only text and
     * output never touch the cell; pure +/- on the current cell (and simple
     * clear loops) stay trackable; anything else makes the value unknown.
     */
    private function applyRawTracking(string $code): void
    {
        $commands = '';
        $length = strlen($code);

        for ($i = 0; $i < $length; $i++) {
            $char = $code[$i];

            if (strpos(self::COMMANDS, $char) !== false) {
                $commands .= $char;
            }
        }

        // Comments only: nothing changes.
        if ($commands === '') {
            return;
        }

        // Trivially known clear loops.
        if ($commands === self::CLEAR_LOOP || $commands === '[+]') {
            $this->value = 0;

            return;
        }

        // Only +/- (and output) on the current cell: net shift is trackable.
        if (strpbrk($commands, ',[]<>') === false) {
            $net = substr_count($commands, '+') - substr_count($commands, '-');

            if ($this->value !== null) {
                $this->value = self::wrap($this->value + $net);
            }

            return;
        }

        // Input, movement or loops: unknown.
        $this->value = null;
    }
}
