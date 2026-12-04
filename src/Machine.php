<?php

declare(strict_types=1);

namespace Laravel\Brainfuck;

use InvalidArgumentException;
use Laravel\Brainfuck\Exception\StepLimitException;
use Laravel\Brainfuck\Exception\TapeException;

/**
 * Interprets folded IR over a fixed ring of 8-bit cells.
 *
 * One executed IR operation is one step. Parsed programs are cached per
 * source string because IR is immutable after parsing; the tape and program
 * counter are rebuilt for every run, so runs never leak state into each other.
 */
final class Machine
{
    private readonly Parser $parser;

    /** @var array<string, list<Op>> */
    private array $cache = [];

    private int $steps = 0;

    public function __construct(
        ?Parser $parser = null,
        private readonly int $cells = 30_000,
        private readonly int $stepLimit = 10_000_000,
    ) {
        if ($cells < 1) {
            throw new InvalidArgumentException('The tape must have at least one cell.');
        }

        if ($stepLimit < 0) {
            throw new InvalidArgumentException('The step limit cannot be negative.');
        }

        $this->parser = $parser ?? new Parser();
    }

    /**
     * @throws Exception\SyntaxException
     * @throws TapeException
     * @throws StepLimitException
     */
    public function run(string $code, string $input = ''): string
    {
        $this->steps = 0;

        return $this->interpret($this->parse($code), $input);
    }

    /**
     * @throws Exception\SyntaxException
     * @throws TapeException
     * @throws StepLimitException
     */
    public function execute(Program $program, string $input = ''): string
    {
        $this->steps = 0;

        return $this->interpret($this->parse($program->code()), $input);
    }

    public function steps(): int
    {
        return $this->steps;
    }

    public function cells(): int
    {
        return $this->cells;
    }

    public function stepLimit(): int
    {
        return $this->stepLimit;
    }

    /**
     * @return list<Op>
     */
    private function parse(string $code): array
    {
        return $this->cache[$code] ??= $this->parser->parse($code);
    }

    /**
     * @param list<Op> $ops
     *
     * @throws TapeException
     * @throws StepLimitException
     */
    private function interpret(array $ops, string $input): string
    {
        /** @var array<int, int> $tape */
        $tape = array_fill(0, $this->cells, 0);

        $cells = $this->cells;
        $limit = $this->stepLimit;
        $pointer = 0;
        $inputLength = strlen($input);
        $inputPosition = 0;
        $output = '';
        $steps = 0;
        $count = count($ops);
        $index = 0;

        while ($index < $count) {
            if ($steps >= $limit) {
                $this->steps = $steps;

                throw new StepLimitException("Step limit of {$limit} exceeded");
            }

            $op = $ops[$index];
            $steps++;

            switch ($op->type) {
                case Op::ADD:
                    $tape[$pointer] = ($tape[$pointer] + $op->arg) & 0xFF;
                    $index++;

                    break;

                case Op::MOVE:
                    $pointer += $op->arg;

                    if ($pointer < 0 || $pointer >= $cells) {
                        $this->steps = $steps;

                        throw new TapeException(
                            "Pointer out of range: {$pointer} (tape has {$cells} cells)"
                        );
                    }

                    $index++;

                    break;

                case Op::OUTPUT:
                    $output .= chr($tape[$pointer]);
                    $index++;

                    break;

                case Op::INPUT:
                    $tape[$pointer] = $inputPosition < $inputLength
                        ? ord($input[$inputPosition])
                        : 0;
                    $inputPosition++;
                    $index++;

                    break;

                case Op::CLEAR:
                    $tape[$pointer] = 0;
                    $index = $op->pair + 1;

                    break;

                case Op::JUMP_IF_ZERO:
                    $index = $tape[$pointer] === 0 ? $op->pair + 1 : $index + 1;

                    break;

                case Op::JUMP_IF_NON_ZERO:
                    $index = $tape[$pointer] !== 0 ? $op->pair : $index + 1;

                    break;

                default:
                    throw new \LogicException("Unknown Brainfuck opcode: {$op->type}");
            }
        }

        $this->steps = $steps;

        return $output;
    }
}
