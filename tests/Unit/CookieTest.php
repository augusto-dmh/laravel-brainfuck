<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use InvalidArgumentException;
use Laravel\Brainfuck\Http\Cookie;
use PHPUnit\Framework\TestCase;

final class CookieTest extends TestCase
{
    public function testHeaderContainsTheExpectedAttributes(): void
    {
        $cookie = new Cookie('session', 'abc 123', 1700000000, '/app', 'example.com', true, true, 'Strict');
        $header = $cookie->toHeader();

        self::assertStringStartsWith('session=abc%20123', $header);
        self::assertStringContainsString('Expires=Tue, 14 Nov 2023 22:13:20 GMT', $header);
        self::assertStringContainsString('Path=/app', $header);
        self::assertStringContainsString('Domain=example.com', $header);
        self::assertStringContainsString('Secure', $header);
        self::assertStringContainsString('HttpOnly', $header);
        self::assertStringContainsString('SameSite=Strict', $header);
    }

    public function testSessionCookiesOmitExpiry(): void
    {
        $header = (new Cookie('session', 'value'))->toHeader();

        self::assertStringNotContainsString('Expires', $header);
        self::assertStringNotContainsString('Max-Age', $header);
        self::assertStringContainsString('SameSite=Lax', $header);
    }

    public function testForgetExpiresInThePast(): void
    {
        $cookie = Cookie::forget('session', '/', 'example.com');

        self::assertLessThan(time(), $cookie->expires());
        self::assertStringContainsString('Max-Age=0', $cookie->toHeader());
        self::assertSame('', $cookie->value());
    }

    public function testSameSiteNoneRequiresSecure(): void
    {
        $cookie = new Cookie('session', 'value', 0, '/', '', true, true, 'none');
        self::assertSame('None', $cookie->sameSite());

        $this->expectException(InvalidArgumentException::class);
        new Cookie('session', 'value', 0, '/', '', false, true, 'None');
    }

    public function testInvalidNamesAndValuesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Cookie('bad name');
    }

    public function testValuesWithSemicolonsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Cookie('session', 'one;two');
    }

    public function testExpiresCanBeChangedOnAClone(): void
    {
        $cookie = new Cookie('session', 'value');
        $updated = $cookie->withExpires(1700000000);

        self::assertNotSame($cookie, $updated);
        self::assertSame(0, $cookie->expires());
        self::assertSame(1700000000, $updated->expires());
    }
}
