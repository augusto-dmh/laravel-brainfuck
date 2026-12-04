<?php

declare(strict_types=1);

namespace Laravel\Brainfuck;

/**
 * A single operation in the parser's intermediate representation.
 *
 * Cells are unsigned 8-bit values, so ADD carries a signed delta rather than
 * a single '+' or '-'. Brackets carry the index of their counterpart so the
 * interpreter and the compiler can jump without rescanning.
 */
final class Op
{
    public const ADD = 1;              // arg = signed delta applied to current cell
    public const MOVE = 2;             // arg = signed pointer delta
    public const OUTPUT = 3;           // arg = 0
    public const INPUT = 4;            // arg = 0
    public const JUMP_IF_ZERO = 5;     // pair = index of matching JUMP_IF_NON_ZERO
    public const JUMP_IF_NON_ZERO = 6; // pair = index of matching JUMP_IF_ZERO
    public const CLEAR = 7;            // current cell := 0; pair = matching closing bracket

    public function __construct(
        public readonly int $type,
        public readonly int $arg = 0,
        public int $pair = -1,
    ) {
    }
}
