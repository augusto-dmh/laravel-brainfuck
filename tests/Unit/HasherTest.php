<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use InvalidArgumentException;
use Laravel\Brainfuck\Hashing\Hasher;
use PHPUnit\Framework\TestCase;

final class HasherTest extends TestCase
{
    public function testMakeAndCheck(): void
    {
        $hasher = new Hasher('bcrypt', ['cost' => 4]);
        $hash = $hasher->make('correct horse battery staple');

        self::assertNotSame('correct horse battery staple', $hash);
        self::assertTrue($hasher->check('correct horse battery staple', $hash));
        self::assertFalse($hasher->check('wrong', $hash));
        self::assertSame('bcrypt', $hasher->algorithm());
    }

    public function testEmptyPasswordsCanBeHashed(): void
    {
        $hasher = new Hasher('bcrypt', ['cost' => 4]);

        self::assertTrue($hasher->check('', $hasher->make('')));
    }

    public function testNeedsRehashDetectsAStrongerCost(): void
    {
        $cheap = new Hasher('bcrypt', ['cost' => 4]);
        $strong = new Hasher('bcrypt', ['cost' => 5]);

        self::assertTrue($strong->needsRehash($cheap->make('secret')));
        self::assertFalse($cheap->needsRehash($cheap->make('secret')));
    }

    public function testUnsupportedAlgorithmsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Hasher('md5');
    }
}
