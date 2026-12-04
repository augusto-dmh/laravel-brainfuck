<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Compiler;
use Laravel\Brainfuck\Machine;
use PHPUnit\Framework\TestCase;

final class EngineParityTest extends TestCase
{
    public function testRandomStraightLineProgramsMatchTheCompiler(): void
    {
        mt_srand(20261203);

        $machine = new Machine();
        $compiler = new Compiler();

        for ($program = 0; $program < 60; $program++) {
            $code = $this->randomProgram(40);
            $compiled = $compiler->compile($code);

            self::assertSame(
                $machine->run($code),
                $compiled->run(),
                "Interpreter/compiler mismatch for program: {$code}",
            );
        }
    }

    public function testOptimizerPreservesRandomPrograms(): void
    {
        mt_srand(48151623);

        $machine = new Machine();
        $compiler = new Compiler();

        for ($program = 0; $program < 40; $program++) {
            $code = $this->randomProgram(30);
            $optimized = $compiler->optimize($code);

            self::assertSame(
                $machine->run($code),
                $machine->run($optimized),
                "Optimizer changed behaviour for program: {$code}",
            );
        }
    }

    public function testInputAndClearLoopsSurviveBothEngines(): void
    {
        $code = ',[.,]';
        $input = 'hello';

        self::assertSame($input, (new Machine())->run($code, $input));
        self::assertSame($input, (new Compiler())->compile($code)->run($input));
        self::assertSame($input, (new Machine())->run((new Compiler())->optimize($code), $input));

        self::assertSame('hello', (new Machine())->run($code, "hello\0world"));
    }

    public function testRandomLoopsMatchTheCompiler(): void
    {
        mt_srand(31337);

        $machine = new Machine();
        $compiler = new Compiler();

        for ($program = 0; $program < 80; $program++) {
            $code = $this->randomLoopProgram(14);
            $input = $this->randomInput();
            $compiled = $compiler->compile($code);

            self::assertSame(
                $machine->run($code, $input),
                $compiled->run($input),
                "Interpreter/compiler mismatch for program: {$code}",
            );
            self::assertSame(
                $machine->run($code, $input),
                $machine->run($compiler->optimize($code), $input),
                "Optimizer changed behaviour for program: {$code}",
            );
        }
    }

    private function randomLoopProgram(int $units): string
    {
        $code = '+'.str_repeat('+', mt_rand(0, 6));
        $pointer = 0;

        for ($unit = 0; $unit < $units; $unit++) {
            $choice = mt_rand(0, 9);

            if ($choice <= 2) {
                $code .= str_repeat(mt_rand(0, 1) === 1 ? '+' : '-', mt_rand(1, 3));

                continue;
            }

            if ($choice <= 5) {
                $destination = mt_rand(0, 12);

                while ($pointer < $destination) {
                    $code .= '>';
                    $pointer++;
                }

                while ($pointer > $destination) {
                    $code .= '<';
                    $pointer--;
                }

                continue;
            }

            if ($choice <= 7) {
                $code .= '.';

                continue;
            }

            // A loop that decrements its counter every iteration always exits.
            $body = str_repeat('.', mt_rand(0, 2)).'-';
            $code .= '['.$body.']';
        }

        return $code;
    }

    private function randomInput(): string
    {
        $length = mt_rand(0, 12);
        $input = '';

        for ($i = 0; $i < $length; $i++) {
            $input .= chr(mt_rand(0, 255));
        }

        return $input;
    }

    public function testClearLoopOptimizationIsSemanticallyEquivalent(): void
    {
        $code = '+++++[---]+++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++.';

        self::assertSame(
            (new Machine())->run($code),
            (new Compiler())->compile($code)->run(),
        );
        self::assertSame(
            (new Machine())->run($code),
            (new Machine())->run((new Compiler())->optimize($code)),
        );
    }

    private function randomProgram(int $operations): string
    {
        $code = '';
        $pointer = 0;

        for ($i = 0; $i < $operations; $i++) {
            $choice = mt_rand(0, 9);

            if ($choice <= 3) {
                $code .= str_repeat('+', mt_rand(1, 4));
                continue;
            }

            if ($choice === 4) {
                $code .= str_repeat('-', mt_rand(1, 4));
                continue;
            }

            if ($choice <= 6) {
                $destination = mt_rand(0, 12);

                while ($pointer !== $destination) {
                    if ($pointer < $destination) {
                        $code .= '>';
                        $pointer++;
                    } else {
                        $code .= '<';
                        $pointer--;
                    }
                }

                continue;
            }

            if ($choice === 7) {
                $code .= '.';
                continue;
            }

            if ($choice === 8) {
                $code .= '[-]';
                continue;
            }

            $code .= ',';
        }

        return $code;
    }
}
