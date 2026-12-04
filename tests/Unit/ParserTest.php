<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Exception\SyntaxException;
use Laravel\Brainfuck\Op;
use Laravel\Brainfuck\Parser;
use PHPUnit\Framework\TestCase;

final class ParserTest extends TestCase
{
    public function testEmptyAndCommentOnlyInputProduceNoOperations(): void
    {
        $parser = new Parser();

        self::assertSame([], $parser->parse(''));
        self::assertSame([], $parser->parse("this is only a comment\nwith two lines"));
        self::assertSame([], $parser->parse("+-<>"));
    }

    public function testConsecutiveAddsAndSubtractsFoldIntoOneSignedDelta(): void
    {
        $ops = (new Parser())->parse('+++---++');

        self::assertCount(1, $ops);
        self::assertSame(Op::ADD, $ops[0]->type);
        self::assertSame(2, $ops[0]->arg);
        self::assertSame(-1, $ops[0]->pair);
    }

    public function testConsecutiveMovesFoldIntoOneSignedDelta(): void
    {
        $ops = (new Parser())->parse('>><<<>>');

        self::assertCount(1, $ops);
        self::assertSame(Op::MOVE, $ops[0]->type);
        self::assertSame(1, $ops[0]->arg);
    }

    public function testFoldingKeepsCommandOrder(): void
    {
        $ops = (new Parser())->parse('+>+<');

        self::assertCount(4, $ops);
        self::assertSame([Op::ADD, Op::MOVE, Op::ADD, Op::MOVE], array_column($ops, 'type'));
        self::assertSame([1, 1, 1, -1], array_column($ops, 'arg'));
    }

    public function testCommentsDoNotBreakFolding(): void
    {
        $ops = (new Parser())->parse('+ comment + more');

        self::assertCount(1, $ops);
        self::assertSame(2, $ops[0]->arg);
    }

    public function testNetZeroRunsAreDropped(): void
    {
        $ops = (new Parser())->parse('+-');

        self::assertSame([], $ops);
    }

    public function testOutputAndInputAreSingleOperations(): void
    {
        $ops = (new Parser())->parse('.,');

        self::assertCount(2, $ops);
        self::assertSame(Op::OUTPUT, $ops[0]->type);
        self::assertSame(Op::INPUT, $ops[1]->type);
        self::assertSame(0, $ops[0]->arg);
        self::assertSame(0, $ops[1]->arg);
    }

    public function testBracketsArePairedByIndex(): void
    {
        $ops = (new Parser())->parse('+[>+<-]');

        self::assertCount(7, $ops);
        self::assertSame(Op::JUMP_IF_ZERO, $ops[1]->type);
        self::assertSame(Op::JUMP_IF_NON_ZERO, $ops[6]->type);
        self::assertSame(6, $ops[1]->pair);
        self::assertSame(1, $ops[6]->pair);
    }

    public function testNestedBracketsArePairedByIndex(): void
    {
        $ops = (new Parser())->parse('[[]]');

        self::assertCount(4, $ops);
        self::assertSame(3, $ops[0]->pair);
        self::assertSame(2, $ops[1]->pair);
        self::assertSame(1, $ops[2]->pair);
        self::assertSame(0, $ops[3]->pair);
    }

    public function testOddDeltaBodyBecomesClearLoop(): void
    {
        $ops = (new Parser())->parse('[-]');

        self::assertCount(3, $ops);
        self::assertSame(Op::CLEAR, $ops[0]->type);
        self::assertSame(0, $ops[0]->arg);
        self::assertSame(2, $ops[0]->pair);
        self::assertSame(Op::ADD, $ops[1]->type);
        self::assertSame(-1, $ops[1]->arg);
        self::assertSame(Op::JUMP_IF_NON_ZERO, $ops[2]->type);
    }

    public function testPlusClearLoopIsDetected(): void
    {
        $ops = (new Parser())->parse('[+]');

        self::assertSame(Op::CLEAR, $ops[0]->type);
        self::assertSame(1, $ops[1]->arg);
        self::assertSame(2, $ops[0]->pair);
        self::assertCount(3, $ops);
    }

    public function testAnyOddDeltaIsAClearLoop(): void
    {
        $parser = new Parser();

        self::assertSame(Op::CLEAR, $parser->parse('[---]')[0]->type);
        self::assertSame(Op::CLEAR, $parser->parse('[+ + +]')[0]->type);
        self::assertSame(Op::CLEAR, $parser->parse('[' . str_repeat('+', 257) . ']')[0]->type);
    }

    public function testEvenDeltaBodyIsNotAClearLoop(): void
    {
        $ops = (new Parser())->parse('[--]');

        self::assertSame(Op::JUMP_IF_ZERO, $ops[0]->type);
        self::assertSame(Op::ADD, $ops[1]->type);
        self::assertSame(Op::JUMP_IF_NON_ZERO, $ops[2]->type);
        self::assertSame(2, $ops[0]->pair);
    }

    public function testMultiOperationBodyIsNotAClearLoop(): void
    {
        $ops = (new Parser())->parse('[->+<]');

        self::assertSame(Op::JUMP_IF_ZERO, $ops[0]->type);
        self::assertNotSame(Op::CLEAR, $ops[1]->type);
    }

    public function testInnerClearLoopIsDetectedInsideOuterLoop(): void
    {
        $ops = (new Parser())->parse('[[-]]');

        self::assertSame(Op::JUMP_IF_ZERO, $ops[0]->type);
        self::assertSame(Op::CLEAR, $ops[1]->type);
        self::assertSame(3, $ops[1]->pair);
        self::assertSame(4, $ops[0]->pair);
    }

    public function testUnmatchedClosingBracketThrows(): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionMessage("offset 0");

        (new Parser())->parse(']');
    }

    public function testUnmatchedClosingBracketAfterCodeThrows(): void
    {
        $this->expectException(SyntaxException::class);

        (new Parser())->parse('+++]');
    }

    public function testUnclosedOpeningBracketThrows(): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionMessage("offset 1");

        (new Parser())->parse('+[>+');
    }

    public function testInnerUnclosedBracketIsReported(): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionMessage("offset 1");

        (new Parser())->parse('[[-');
    }

    public function testReturnedListIsDenseFromZero(): void
    {
        $ops = (new Parser())->parse('+.');

        self::assertSame([0, 1], array_keys($ops));
    }
}
