<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\CompiledProgram;
use Laravel\Brainfuck\Compiler;
use Laravel\Brainfuck\Exception\StepLimitException;
use Laravel\Brainfuck\Exception\TapeException;
use Laravel\Brainfuck\Machine;
use PHPUnit\Framework\TestCase;

final class CompilerTest extends TestCase
{
    private const HELLO_WORLD = '++++++++++[>+++++++>++++++++++>+++>+<<<<-]>++.>+.+++++++..+++.>++.<<+++++++++++++++.>.+++.------.--------.>+.>.';

    public function testCompiledHelloWorldMatchesInterpreter(): void
    {
        $compiled = (new Compiler())->compile(self::HELLO_WORLD);

        self::assertSame("Hello World!\n", $compiled->run());
        self::assertSame((new Machine())->run(self::HELLO_WORLD), $compiled->run());
    }

    public function testToPhpProducesASelfContainedClosureSource(): void
    {
        $php = (new Compiler())->toPhp('+++.');

        self::assertStringStartsWith('function (string $input): string {', $php);
        self::assertStringEndsWith("}\n", $php);
        self::assertStringNotContainsString('$this', $php);
        self::assertSame($php, (new Compiler())->toPhp('+++.'));
    }

    public function testGeneratedSourceRunsStandalone(): void
    {
        $php = (new Compiler())->toPhp('++++[->++++++++<]>.');
        $runner = eval('return ' . $php . ';');

        self::assertInstanceOf(\Closure::class, $runner);
        self::assertSame((new Machine())->run('++++[->++++++++<]>.'), $runner(''));
    }

    public function testInterpreterAndCompilerAgreeOnPrograms(): void
    {
        $cases = [
            ['', ''],
            ['+.', ''],
            ['+++.', ''],
            ['-.', ''],
            [str_repeat('+', 256) . '.', ''],
            [str_repeat('-', 255) . '.', ''],
            ['++[>++[>+++<-]<-]>>.', ''],
            ['+++++[-]++.', ''],
            ['+++++[+]++.', ''],
            ['>+.<-.', ''],
            ['+++[>+++<-]>.', ''],
            [',[->+<]>.', 'A'],
            [',.,.,.', 'AB'],
            ['a comment + another comment .', ''],
        ];

        foreach ($cases as [$code, $input]) {
            self::assertSame(
                (new Machine())->run($code, $input),
                (new Compiler())->compile($code)->run($input),
                "Parity failed for {$code}"
            );
        }
    }

    public function testInterpreterAndCompilerAgreeOnCat(): void
    {
        $compiler = new Compiler();
        $machine = new Machine();

        self::assertSame('hello, brainfuck', $compiler->compile(',[.,]')->run('hello, brainfuck'));
        self::assertSame($machine->run(',[.,]', 'hello'), $compiler->compile(',[.,]')->run('hello'));

        $binary = "\x01\x7F\x80\xFF\xFE";
        self::assertSame($binary, $compiler->compile(',[.,]')->run($binary));
        self::assertSame("A", $compiler->compile(',[.,]')->run("A\x00B"));
    }

    public function testCompiledProgramIsReusable(): void
    {
        $compiled = (new Compiler())->compile(',[.,]');

        self::assertSame('first', $compiled->run('first'));
        self::assertSame('second', $compiled->run('second'));
        self::assertSame('', $compiled->run(''));
        self::assertSame('third', $compiled->run('third'));
    }

    public function testCompiledProgramExposesSource(): void
    {
        $compiler = new Compiler();
        $compiled = $compiler->compile('+++.');

        self::assertSame('+++.', $compiled->source());
        self::assertSame($compiler->toPhp('+++.'), $compiled->phpSource());
    }

    public function testCompiledProgramCanBeBuiltFromSourceAlone(): void
    {
        $php = (new Compiler())->toPhp('+++.');

        $program = new CompiledProgram($php);
        self::assertNull($program->source());
        self::assertSame("\x03", $program->run());
    }

    public function testCompiledProgramThrowsTapeExceptionBelowZero(): void
    {
        $this->expectException(TapeException::class);

        (new Compiler())->compile('<')->run();
    }

    public function testCompiledProgramThrowsTapeExceptionAtTapeSize(): void
    {
        $this->expectException(TapeException::class);

        (new Compiler(cells: 2))->compile('>>>')->run();
    }

    public function testCompiledProgramAcceptsSmallTapes(): void
    {
        self::assertSame("\x01", (new Compiler(cells: 2))->compile('>+.')->run());
    }

    public function testCompiledProgramThrowsStepLimitException(): void
    {
        $this->expectException(StepLimitException::class);

        (new Compiler(stepLimit: 100))->compile('+[]')->run();
    }

    public function testOptimizeDropsCommentsAndNetZeroRuns(): void
    {
        $compiler = new Compiler();

        self::assertSame('', $compiler->optimize('a comment'));
        self::assertSame('', $compiler->optimize('+-'));
        self::assertSame('++++', $compiler->optimize('++  ++ de ad'));
        self::assertSame('>+<.', $compiler->optimize('abc>><+<.'));
    }

    public function testOptimizeFoldsAddsModulo256(): void
    {
        $compiler = new Compiler();

        self::assertSame('', $compiler->optimize(str_repeat('+', 256)));
        self::assertSame('+', $compiler->optimize(str_repeat('-', 255)));
        self::assertSame(str_repeat('-', 127), $compiler->optimize(str_repeat('+', 129)));
        self::assertSame('-', $compiler->optimize('-'));
    }

    public function testOptimizeKeepsClearLoops(): void
    {
        $compiler = new Compiler();

        self::assertSame('[-]', $compiler->optimize('[-]'));
        self::assertSame('[-]', $compiler->optimize('[+]'));
        self::assertSame('[--]', $compiler->optimize('[--]'));
        self::assertSame('[[-]]', $compiler->optimize('[[-]]'));
        self::assertSame('+++[>+++<-]>.[-]', $compiler->optimize('+++[>+++<-]>.[-]'));
    }

    public function testOptimizePreservesSemantics(): void
    {
        $machine = new Machine();
        $compiler = new Compiler();

        $programs = [
            '',
            '+++.',
            '+++[>+++<-]>.',
            '+++++[-]++.',
            '++++[>++++[>++++<-]<-]>>.',
            ',[.,]',
        ];

        foreach ($programs as $code) {
            $optimized = $compiler->optimize($code);

            self::assertSame(
                $machine->run($code, 'abc'),
                $machine->run($optimized, 'abc'),
                "Optimizer changed the behaviour of {$code}"
            );
            self::assertSame(
                $machine->run($code, 'abc'),
                $compiler->compile($optimized)->run('abc')
            );
        }
    }

    public function testOptimizeIsIdempotent(): void
    {
        $compiler = new Compiler();

        $programs = ['', '+++.', '+++[>+++<-]>.', '+++++[-]++.', '[[-]]', '-', str_repeat('+', 300)];

        foreach ($programs as $code) {
            $once = $compiler->optimize($code);

            self::assertSame($once, $compiler->optimize($once), "Not idempotent for {$code}");
        }
    }
}
