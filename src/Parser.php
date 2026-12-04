<?php

declare(strict_types=1);

namespace Laravel\Brainfuck;

use Laravel\Brainfuck\Exception\SyntaxException;

/**
 * Turns Brainfuck source into validated, folded IR.
 *
 * Runs of '+'/'-' and '>'/'<' collapse into a single ADD or MOVE, net-zero
 * runs disappear, and "clear loops" such as [-] become a single CLEAR op.
 * Bracket indices are positions in the returned list, which stays dense
 * from 0.
 */
final class Parser
{
    /**
     * @return list<Op>
     *
     * @throws SyntaxException when a bracket has no partner
     */
    public function parse(string $code): array
    {
        [$ops, $offsets] = $this->fold($this->scan($code));

        /** @var list<int> $stack open bracket indices */
        $stack = [];
        $count = count($ops);

        for ($index = 0; $index < $count; $index++) {
            $op = $ops[$index];

            if ($op->type === Op::JUMP_IF_ZERO) {
                $stack[] = $index;

                continue;
            }

            if ($op->type !== Op::JUMP_IF_NON_ZERO) {
                continue;
            }

            $open = array_pop($stack);

            if ($open === null) {
                throw new SyntaxException("Unmatched ']' at offset {$offsets[$index]}");
            }

            $ops[$open]->pair = $index;
            $ops[$index]->pair = $open;
        }

        if ($stack !== []) {
            $unclosed = $stack[count($stack) - 1];

            throw new SyntaxException("Unclosed '[' at offset {$offsets[$unclosed]}");
        }

        return $this->foldClearLoops($ops);
    }

    /**
     * @return list<array{int, int, int}> type, signed delta and source offset
     */
    private function scan(string $code): array
    {
        $tokens = [];
        $length = strlen($code);

        for ($i = 0; $i < $length; $i++) {
            $type = match ($code[$i]) {
                '+' => Op::ADD,
                '-' => Op::ADD,
                '>' => Op::MOVE,
                '<' => Op::MOVE,
                '.' => Op::OUTPUT,
                ',' => Op::INPUT,
                '[' => Op::JUMP_IF_ZERO,
                ']' => Op::JUMP_IF_NON_ZERO,
                default => null,
            };

            if ($type === null) {
                continue;
            }

            $delta = match ($code[$i]) {
                '+' => 1,
                '-' => -1,
                '>' => 1,
                '<' => -1,
                default => 0,
            };

            $tokens[] = [$type, $delta, $i];
        }

        return $tokens;
    }

    /**
     * @param list<array{int, int, int}> $tokens
     *
     * @return array{list<Op>, list<int>} folded ops and their source offsets
     */
    private function fold(array $tokens): array
    {
        /** @var list<Op> $ops */
        $ops = [];

        /** @var list<int> $offsets */
        $offsets = [];

        foreach ($tokens as [$type, $delta, $offset]) {
            $lastIndex = count($ops) - 1;
            $last = $lastIndex >= 0 ? $ops[$lastIndex] : null;
            $foldable = $type === Op::ADD || $type === Op::MOVE;

            if ($last !== null && $foldable && $last->type === $type) {
                $merged = $last->arg + $delta;

                if ($merged === 0) {
                    array_pop($ops);
                    array_pop($offsets);
                } else {
                    $ops[$lastIndex] = new Op($type, $merged);
                    $offsets[$lastIndex] = $offset;
                }

                continue;
            }

            $ops[] = new Op($type, $delta);
            $offsets[] = $offset;
        }

        return [$ops, array_values($offsets)];
    }

    /**
     * @param list<Op> $ops
     *
     * @return list<Op>
     */
    private function foldClearLoops(array $ops): array
    {
        $count = count($ops);

        for ($i = 0; $i < $count; $i++) {
            $op = $ops[$i];

            if ($op->type !== Op::JUMP_IF_ZERO || $op->pair !== $i + 2) {
                continue;
            }

            $body = $ops[$i + 1];
            $close = $ops[$i + 2];

            if ($body->type !== Op::ADD || $close->type !== Op::JUMP_IF_NON_ZERO) {
                continue;
            }

            // Any odd delta reaches zero modulo 256, so the loop always clears
            // the cell. Even deltas may never reach zero, so they stay loops.
            if ($body->arg % 2 === 0) {
                continue;
            }

            // Keep the body and closing bracket in place so every index that
            // was computed during pairing stays valid; they are unreachable.
            $ops[$i] = new Op(Op::CLEAR, 0, $i + 2);
        }

        return array_values($ops);
    }
}
