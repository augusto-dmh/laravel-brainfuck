<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Exception\StepLimitException;
use Laravel\Brainfuck\Exception\TapeException;
use Laravel\Brainfuck\Machine;
use Laravel\Brainfuck\Program;
use PHPUnit\Framework\TestCase;

final class MachineTest extends TestCase
{
    private const HELLO_WORLD = '++++++++++[>+++++++>++++++++++>+++>+<<<<-]>++.>+.+++++++..+++.>++.<<+++++++++++++++.>.+++.------.--------.>+.>.';

    public function testRunsCanonicalHelloWorld(): void
    {
        $machine = new Machine();

        self::assertSame("Hello World!\n", $machine->run(self::HELLO_WORLD));
        self::assertGreaterThan(0, $machine->steps());
    }

    public function testStepsIsZeroBeforeTheFirstRun(): void
    {
        $machine = new Machine();

        self::assertSame(0, $machine->steps());
        $machine->run('+.');
        self::assertSame(2, $machine->steps());
    }

    public function testCatCopiesInputUntilEof(): void
    {
        $machine = new Machine();

        self::assertSame('hello, brainfuck', $machine->run(',[.,]', 'hello, brainfuck'));
        self::assertSame('', $machine->run(',[.,]', ''));
        self::assertSame(2, $machine->steps());
    }

    public function testCatPreservesBinaryBytes(): void
    {
        $machine = new Machine();
        $input = "\x01\x7F\x80\xFF\xFE";

        self::assertSame($input, $machine->run(',[.,]', $input));
        // A NUL byte is the loop condition, so cat stops there.
        self::assertSame("A", $machine->run(',[.,]', "A\x00B"));
    }

    public function testReadingPastEndOfInputYieldsZero(): void
    {
        $machine = new Machine();

        self::assertSame("A\x00", $machine->run(',.,.', 'A'));
    }

    public function testCellsWrapAtEightBits(): void
    {
        $machine = new Machine();

        self::assertSame("\xFF", $machine->run('-.'));
        self::assertSame("\x00", $machine->run(str_repeat('+', 256) . '.'));
        self::assertSame("\x01", $machine->run(str_repeat('+', 257) . '.'));
        self::assertSame("\x01", $machine->run(str_repeat('-', 255) . '.'));
    }

    public function testNegativePointerThrowsTapeException(): void
    {
        $this->expectException(TapeException::class);

        (new Machine())->run('<');
    }

    public function testPointerAtTapeSizeThrowsTapeException(): void
    {
        $this->expectException(TapeException::class);

        (new Machine(cells: 2))->run('>>>');
    }

    public function testPointerInsideSmallTapeIsAllowed(): void
    {
        $machine = new Machine(cells: 2);

        self::assertSame("\x01", $machine->run('>+.'));
        self::assertSame(2, $machine->cells());
    }

    public function testStepLimitStopsRunawayLoop(): void
    {
        $machine = new Machine(stepLimit: 100);

        try {
            $machine->run('+[]');
            self::fail('Expected a StepLimitException.');
        } catch (StepLimitException $exception) {
            self::assertStringContainsString('100', $exception->getMessage());
        }

        self::assertSame(100, $machine->steps());
    }

    public function testZeroStepLimitStopsAnyProgram(): void
    {
        $this->expectException(StepLimitException::class);

        (new Machine(stepLimit: 0))->run('+');
    }

    public function testMachineIsReusableAcrossRuns(): void
    {
        $machine = new Machine();

        self::assertSame('abc', $machine->run(',[.,]', 'abc'));
        self::assertSame('xyz', $machine->run(',[.,]', 'xyz'));
        self::assertSame("\x01", $machine->run('+.'));
        self::assertSame(2, $machine->steps());
    }

    public function testMachineRecoversAfterTapeException(): void
    {
        $machine = new Machine();

        try {
            $machine->run('<');
            self::fail('Expected a TapeException.');
        } catch (TapeException) {
            // expected
        }

        self::assertSame("\x05", $machine->run('+++++.'));
    }

    public function testExecutesProgramValueObject(): void
    {
        $machine = new Machine();
        $program = Program::fromString('+++.', 'threes');

        self::assertSame("\x03", $machine->execute($program));
    }

    public function testStepLimitAccessor(): void
    {
        $machine = new Machine(null, 10, 1234);

        self::assertSame(10, $machine->cells());
        self::assertSame(1234, $machine->stepLimit());
    }

    public function testNestedLoopsComputeProduct(): void
    {
        self::assertSame("\x0C", (new Machine())->run('++[>++[>+++<-]<-]>>.'));
    }

    public function testClearLoopZeroesTheCell(): void
    {
        $machine = new Machine();

        self::assertSame("\x02", $machine->run('+++++[-]++.'));
        self::assertSame("\x02", $machine->run('+++++[+]++.'));
    }

    public function testCommentsAreIgnored(): void
    {
        self::assertSame("\x01", (new Machine())->run('a + b . c'));
    }
}
