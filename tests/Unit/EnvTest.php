<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Support\Env;
use PHPUnit\Framework\TestCase;

final class EnvTest extends TestCase
{
    private string $file = '';

    protected function setUp(): void
    {
        Env::reset();
        $this->file = sys_get_temp_dir().'/bf-env-'.bin2hex(random_bytes(4)).'.env';
    }

    protected function tearDown(): void
    {
        Env::reset();

        if ($this->file !== '' && is_file($this->file)) {
            @unlink($this->file);
        }
    }

    public function testParsesValuesQuotesAndComments(): void
    {
        file_put_contents($this->file, <<<'ENV'
# comment
APP_NAME="Laravel Brainfuck"
APP_ENV=local
APP_DEBUG=true
APP_PORT=8080
QUOTED='single value'
ESCAPED="line\nbreak"
EMPTY=
ENV);

        Env::load($this->file);

        self::assertSame('Laravel Brainfuck', Env::get('APP_NAME'));
        self::assertSame('local', Env::get('APP_ENV'));
        self::assertTrue(Env::bool('APP_DEBUG'));
        self::assertSame(8080, Env::int('APP_PORT'));
        self::assertSame('single value', Env::get('QUOTED'));
        self::assertSame("line\nbreak", Env::get('ESCAPED'));
        self::assertSame('', Env::get('EMPTY'));
        self::assertSame('default', Env::get('MISSING', 'default'));
        self::assertFalse(Env::bool('MISSING'));
        self::assertSame(5, Env::int('MISSING', 5));
    }

    public function testMissingFileIsIgnored(): void
    {
        Env::load($this->file);

        self::assertNull(Env::get('APP_NAME'));
    }
}
