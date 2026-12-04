<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Bf;
use PHPUnit\Framework\TestCase;

final class BfTest extends TestCase
{
    public function testItRunsInlineCode(): void
    {
        self::assertSame("\x03", Bf::run('+++.'));
    }

    public function testItBuildsAnEchoProgram(): void
    {
        self::assertSame('Laravel Brainfuck', Bf::run(Bf::echo('Laravel Brainfuck')));
    }

    public function testItBuildsACatProgram(): void
    {
        self::assertSame("one\ntwo", Bf::run(Bf::cat(), "one\ntwo"));
    }

    public function testItCompilesAndRunsAProgram(): void
    {
        $compiled = Bf::compile('++++++++[>+<-]>+.');

        self::assertSame("\t", $compiled->run());
        self::assertSame("\t", Bf::run('++++++++[>+<-]>+.'));
    }

    public function testItRendersATemplate(): void
    {
        self::assertSame(
            'Hello, Augusto!',
            Bf::render('Hello, {{ name }}!', ['name' => 'Augusto']),
        );
    }
}
