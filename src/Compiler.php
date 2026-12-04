<?php

declare(strict_types=1);

namespace Laravel\Brainfuck;

use InvalidArgumentException;
use Laravel\Brainfuck\Exception\SyntaxException;

/**
 * Compiles Brainfuck to a self-contained PHP closure.
 *
 * Brackets become native PHP loops and clear loops become a single
 * assignment. The generated source only references its own locals, so a
 * compiled program can run any number of times. It reads nothing from this
 * compiler, which is why the closure is portable and reproducible.
 */
final class Compiler
{
    private readonly Parser $parser;

    public function __construct(
        private readonly int $cells = 30_000,
        private readonly int $stepLimit = 10_000_000,
    ) {
        if ($cells < 1) {
            throw new InvalidArgumentException('The tape must have at least one cell.');
        }

        if ($stepLimit < 0) {
            throw new InvalidArgumentException('The step limit cannot be negative.');
        }

        $this->parser = new Parser();
    }

    /**
     * Returns the source of `function (string $input): string`.
     *
     * @throws SyntaxException
     */
    public function toPhp(string $code): string
    {
        $ops = $this->parser->parse($code);
        $count = count($ops);

        $lines = [];
        $lines[] = 'function (string $input): string {';
        $lines[] = $this->line(1, '$tape = \array_fill(0, ' . $this->cells . ', 0);');
        $lines[] = $this->line(1, '$ptr = 0;');
        $lines[] = $this->line(1, '$pos = 0;');
        $lines[] = $this->line(1, '$length = \strlen($input);');
        $lines[] = $this->line(1, '$output = \'\';');
        $lines[] = $this->line(1, '$steps = 0;');

        $indent = 1;
        $needsGuard = true;

        for ($index = 0; $index < $count; $index++) {
            $op = $ops[$index];

            if ($needsGuard) {
                $lines[] = $this->guard($indent);
            }

            switch ($op->type) {
                case Op::ADD:
                    $lines[] = $this->line(
                        $indent,
                        '$tape[$ptr] = ($tape[$ptr] ' . $this->sign($op->arg)
                        . ' ' . abs($op->arg) . ') & 0xFF;'
                    );
                    $needsGuard = true;

                    break;

                case Op::MOVE:
                    $lines[] = $this->line(
                        $indent,
                        '$ptr ' . $this->sign($op->arg) . '= ' . abs($op->arg) . ';'
                    );
                    $lines[] = $this->line(
                        $indent,
                        'if ($ptr < 0 || $ptr >= ' . $this->cells . ') {'
                    );
                    $lines[] = $this->line(
                        $indent + 1,
                        'throw new \Laravel\Brainfuck\Exception\TapeException('
                        . '\'Pointer out of range: \' . $ptr . \' (tape has '
                        . $this->cells . ' cells)\');'
                    );
                    $lines[] = $this->line($indent, '}');
                    $needsGuard = true;

                    break;

                case Op::OUTPUT:
                    $lines[] = $this->line($indent, '$output .= \chr($tape[$ptr]);');
                    $needsGuard = true;

                    break;

                case Op::INPUT:
                    $lines[] = $this->line($indent, 'if ($pos < $length) {');
                    $lines[] = $this->line($indent + 1, '$tape[$ptr] = \ord($input[$pos]);');
                    $lines[] = $this->line($indent + 1, '$pos++;');
                    $lines[] = $this->line($indent, '} else {');
                    $lines[] = $this->line($indent + 1, '$tape[$ptr] = 0;');
                    $lines[] = $this->line($indent, '}');
                    $needsGuard = true;

                    break;

                case Op::CLEAR:
                    $lines[] = $this->line($indent, '$tape[$ptr] = 0;');
                    // The folded body and its closing bracket are unreachable.
                    $index = $op->pair;
                    $needsGuard = true;

                    break;

                case Op::JUMP_IF_ZERO:
                    $lines[] = $this->line($indent, 'while ($tape[$ptr] !== 0) {');
                    // Guard every iteration so even an empty body ([]) cannot
                    // spin forever; the first body op reuses this guard.
                    $lines[] = $this->guard($indent + 1);
                    $indent++;
                    $needsGuard = false;

                    break;

                case Op::JUMP_IF_NON_ZERO:
                    $indent--;
                    $lines[] = $this->line($indent, '}');
                    $needsGuard = true;

                    break;

                default:
                    throw new \LogicException("Unknown Brainfuck opcode: {$op->type}");
            }
        }

        $lines[] = $this->line(1, 'return $output;');
        $lines[] = '}';

        return implode("\n", $lines) . "\n";
    }

    /**
     * @throws SyntaxException
     */
    public function compile(string $code): CompiledProgram
    {
        return new CompiledProgram($this->toPhp($code), $code);
    }

    /**
     * Canonical Brainfuck with the same semantics: comments and net-zero runs
     * removed, runs folded and clear loops rewritten as [-].
     *
     * @throws SyntaxException
     */
    public function optimize(string $code): string
    {
        $result = '';
        $ops = $this->parser->parse($code);
        $count = count($ops);

        for ($index = 0; $index < $count; $index++) {
            $op = $ops[$index];

            switch ($op->type) {
                case Op::ADD:
                    $result .= $this->signedRun($op->arg, '+', '-');

                    break;

                case Op::MOVE:
                    $result .= $this->signedRun($op->arg, '>', '<');

                    break;

                case Op::OUTPUT:
                    $result .= '.';

                    break;

                case Op::INPUT:
                    $result .= ',';

                    break;

                case Op::CLEAR:
                    $result .= '[-]';
                    // The folded body and its closing bracket are unreachable.
                    $index = $op->pair;

                    break;

                case Op::JUMP_IF_ZERO:
                    $result .= '[';

                    break;

                case Op::JUMP_IF_NON_ZERO:
                    $result .= ']';

                    break;
            }
        }

        return $result;
    }

    /**
     * Emits the shortest +/- (or >/<) run for a delta, preferring the
     * positive direction on the 128-step tie for cells.
     */
    private function signedRun(int $delta, string $positive, string $negative): string
    {
        if ($positive === '+') {
            $delta = (($delta % 256) + 256) % 256;

            if ($delta > 128) {
                $delta -= 256;
            }
        }

        return $delta >= 0
            ? str_repeat($positive, $delta)
            : str_repeat($negative, -$delta);
    }

    private function sign(int $delta): string
    {
        return $delta < 0 ? '-' : '+';
    }

    private function line(int $indent, string $code): string
    {
        return str_repeat('    ', $indent) . $code;
    }

    private function guard(int $indent): string
    {
        return $this->line($indent, 'if (++$steps > ' . $this->stepLimit . ') {')
            . "\n" . $this->line(
                $indent + 1,
                'throw new \Laravel\Brainfuck\Exception\StepLimitException('
                . '\'Step limit of ' . $this->stepLimit . ' exceeded\');'
            )
            . "\n" . $this->line($indent, '}');
    }
}
