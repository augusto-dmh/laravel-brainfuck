<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use InvalidArgumentException;
use Laravel\Brainfuck\Program;
use PHPUnit\Framework\TestCase;

final class ProgramTest extends TestCase
{
    public function testItWrapsInlineCode(): void
    {
        $program = Program::fromString('+.', 'add-one');

        self::assertSame('+.', $program->code());
        self::assertSame('+.', (string) $program);
        self::assertSame('add-one', $program->name());
    }

    public function testItLoadsAProgramFromDisk(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bf_');
        self::assertIsString($path);

        try {
            file_put_contents($path, '+++.');

            $program = Program::fromFile($path);

            self::assertSame('+++.', $program->code());
            self::assertSame(basename($path), $program->name());
        } finally {
            @unlink($path);
        }
    }

    public function testItRejectsMissingFiles(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Program::fromFile(sys_get_temp_dir().'/does-not-exist-'.bin2hex(random_bytes(4)).'.bf');
    }
}
