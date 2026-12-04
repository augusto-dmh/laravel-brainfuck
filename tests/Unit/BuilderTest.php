<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use InvalidArgumentException;
use Laravel\Brainfuck\Builder;
use Laravel\Brainfuck\Machine;
use Laravel\Brainfuck\Program;
use PHPUnit\Framework\TestCase;

final class BuilderTest extends TestCase
{
    public function testMakeReturnsBuilderWithEmptyCode(): void
    {
        $builder = Builder::make();

        self::assertInstanceOf(Builder::class, $builder);
        self::assertSame('', $builder->code());
    }

    public function testRawAppendsVerbatim(): void
    {
        $builder = Builder::make()->raw('++[-]')->raw(',.');

        self::assertSame('++[-],.', $builder->code());
    }

    public function testAddEmitsShortestRuns(): void
    {
        self::assertSame('+++', Builder::make()->add(3)->code());
        self::assertSame('---', Builder::make()->add(-3)->code());
        self::assertSame('', Builder::make()->add(0)->code());
    }

    public function testAddUsesWrappingCellForShortestRun(): void
    {
        // On an 8-bit cell +255 == -1 and +256 == nothing; shortest run wins.
        self::assertSame('-', Builder::make()->add(255)->code());
        self::assertSame('+', Builder::make()->add(-255)->code());
        self::assertSame('', Builder::make()->add(256)->code());
        self::assertSame('+', Builder::make()->add(257)->code());
        self::assertSame('++++', Builder::make()->add(4)->code());
    }

    public function testAddTracksKnownValue(): void
    {
        // Known value 5; 'a' is 97; no clearing, exact +92 run, one output.
        $code = Builder::make()->clear()->add(3)->add(2)->echo('a')->code();

        self::assertSame('[-]+++++' . str_repeat('+', 92) . '.', $code);
    }

    public function testMoveEmitsShortestAndKeepsValue(): void
    {
        self::assertSame('>>', Builder::make()->right(2)->code());
        self::assertSame('<<<', Builder::make()->left(3)->code());
        self::assertSame('>', Builder::make()->move(1)->code());
        self::assertSame('<<', Builder::make()->move(-2)->code());
        self::assertSame('', Builder::make()->move(0)->code());
        self::assertSame('', Builder::make()->right(0)->code());
        self::assertSame('', Builder::make()->left(0)->code());

        // move keeps the known value: after clear + move, value is still 0.
        $builder = Builder::make()->clear()->move(5);

        self::assertSame('[-]>>>>>', $builder->code());
        self::assertSame('[-]>>>>>' . str_repeat('+', 97) . '.', $builder->echo('a')->code());
    }

    public function testOutputAndInputCounts(): void
    {
        self::assertSame('.', Builder::make()->output()->code());
        self::assertSame('...', Builder::make()->output(3)->code());
        self::assertSame('', Builder::make()->output(0)->code());
        self::assertSame(',', Builder::make()->input()->code());
        self::assertSame(',,', Builder::make()->input(2)->code());
        self::assertSame('', Builder::make()->input(0)->code());
    }

    public function testNegativeOutputCountThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Builder::make()->output(-1);
    }

    public function testNegativeInputCountThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Builder::make()->input(-1);
    }

    public function testClearEmitsClearLoopAndKnownZero(): void
    {
        $builder = Builder::make()->raw('+++++')->clear();

        self::assertSame('+++++[-]', $builder->code());
        self::assertSame('+++++[-]' . str_repeat('+', 97) . '.', $builder->echo('a')->code());
    }

    public function testEchoOnUnknownCellEmitsClearFirst(): void
    {
        // Fresh builder: current cell unknown.
        self::assertSame('[-]' . str_repeat('+', 97) . '.', Builder::make()->echo('a')->code());

        // After input: unknown.
        $afterInput = Builder::make()->clear()->input()->echo('a');

        self::assertSame('[-],[-]' . str_repeat('+', 97) . '.', $afterInput->code());

        // After loop: unknown.
        $afterLoop = Builder::make()->clear()->loop('+')->echo('a');

        self::assertSame('[-][+][-]' . str_repeat('+', 97) . '.', $afterLoop->code());

        // After raw with cell-affecting commands: unknown.
        $afterRaw = Builder::make()->clear()->raw(',')->echo('a');

        self::assertSame('[-],[-]' . str_repeat('+', 97) . '.', $afterRaw->code());
    }

    public function testEchoKnownValueEmitsOptimalDelta(): void
    {
        // 'a' = 97 -> 'b' = 98: one '+'. 'b' -> 'A' (65): 33 '-'.
        $builder = Builder::make()->clear()->echo('a');

        self::assertSame('[-]' . str_repeat('+', 97) . '.+.', $builder->echo('b')->code());

        $builder2 = Builder::make()->clear()->echo('b');

        self::assertSame(
            '[-]' . str_repeat('+', 98) . '.' . str_repeat('-', 33) . '.',
            $builder2->echo('A')->code()
        );
    }

    public function testConsecutiveEchoesAreOptimal(): void
    {
        // No re-clearing; minimal shifts; repeated byte needs no shift at all.
        $code = Builder::make()->clear()->echo('a')->echo('a')->echo('b')->code();

        self::assertSame('[-]' . str_repeat('+', 97) . '..+.', $code);
    }

    public function testEchoWrapsOnEightBitCellShortestRun(): void
    {
        // 0 -> 255 is one '-' on a wrapping cell.
        $code = Builder::make()->clear()->echo("\xFF")->code();

        self::assertSame('[-]-.', $code);
        self::assertSame("\xFF", (new Machine())->run($code));
    }

    public function testEchoEmptyStringEmitsNothing(): void
    {
        self::assertSame('', Builder::make()->echo('')->code());
    }

    public function testEchoEmitsUtf8ByteByByte(): void
    {
        $code = Builder::make()->clear()->echo('é')->code(); // 0xC3 0xA9

        self::assertSame('é', (new Machine())->run($code));
    }

    public function testReadValueEmitsReadEchoLoopAndEndsKnownZero(): void
    {
        $builder = Builder::make()->clear()->readValue();

        self::assertSame('[-],[.,]', $builder->code());
        // Known value 0 after readValue: 'a' needs only +97, no clear.
        self::assertSame('[-],[.,]' . str_repeat('+', 97) . '.', $builder->echo('a')->code());
    }

    public function testCatEmitsReadEchoLoopAndEndsKnownZero(): void
    {
        $builder = Builder::make()->clear()->cat();

        self::assertSame('[-],[.,]', $builder->code());
        self::assertSame('[-],[.,]' . str_repeat('+', 97) . '.', $builder->echo('a')->code());
    }

    public function testReadValueEchoesOneNulTerminatedValueAtRuntime(): void
    {
        $code = Builder::make()->readValue()->code();
        $machine = new Machine();

        self::assertSame('abc', $machine->run($code, "abc\0rest"));
        self::assertSame('abc', $machine->run($code, 'abc')); // EOF acts as NUL
        self::assertSame('', $machine->run($code, "\0rest")); // empty value
        self::assertSame('', $machine->run($code, '')); // EOF immediately
    }

    public function testCatEchoesInputAtRuntime(): void
    {
        $code = Builder::make()->cat()->code();

        self::assertSame('hello world', (new Machine())->run($code, 'hello world'));
        self::assertSame('', (new Machine())->run($code, ''));
    }

    public function testInputMakesValueUnknown(): void
    {
        // One ',' then echo: cell content comes from input, so emit [-] first.
        $code = Builder::make()->clear()->input()->echo('a')->code();

        self::assertSame('[-],[-]' . str_repeat('+', 97) . '.', $code);
    }

    public function testLoopEmitsBracketedBodyAndMakesValueUnknown(): void
    {
        $builder = Builder::make()->clear()->loop('-');

        self::assertSame('[-][-]', $builder->code());
        // Tracking is conservatively unknown, so echo clears first. Runtime output is unaffected.
        $code = $builder->echo('a')->code();

        self::assertSame('[-][-][-]' . str_repeat('+', 97) . '.', $code);
        self::assertSame('a', (new Machine())->run($code));
    }

    public function testRawCommentOnlyKeepsKnownValue(): void
    {
        $code = Builder::make()->clear()->raw('just a comment')->echo('a')->code();

        self::assertSame('[-]just a comment' . str_repeat('+', 97) . '.', $code);
    }

    public function testBuiltEchoProgramRunsOnMachine(): void
    {
        $code = Builder::make()->echo('Hello, World!')->code();

        self::assertSame('Hello, World!', (new Machine())->run($code));
    }

    public function testProgramSnapshot(): void
    {
        $builder = Builder::make()->echo('hi');

        $program = $builder->program();

        self::assertInstanceOf(Program::class, $program);
        self::assertSame('builder', $program->name());
        self::assertSame($builder->code(), $program->code());

        $named = $builder->program('greeting');

        self::assertSame('greeting', $named->name());
        self::assertSame('hi', (new Machine())->execute($named));
    }
}
