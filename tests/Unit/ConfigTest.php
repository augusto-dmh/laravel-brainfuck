<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Config\Repository;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ConfigTest extends TestCase
{
    public function testDotNotation(): void
    {
        $config = new Repository([
            'app' => ['name' => 'Brainfuck', 'debug' => false],
            'database' => ['default' => 'sqlite'],
        ]);

        self::assertSame('Brainfuck', $config->get('app.name'));
        self::assertFalse($config->get('app.debug'));
        self::assertSame('fallback', $config->get('app.missing', 'fallback'));
        self::assertTrue($config->has('database.default'));
        self::assertFalse($config->has('database.host'));
    }

    public function testSetCreatesIntermediateArrays(): void
    {
        $config = new Repository();
        $config->set('cache.stores.file.path', '/tmp/cache');

        self::assertSame('/tmp/cache', $config->get('cache.stores.file.path'));
        self::assertSame(['cache' => ['stores' => ['file' => ['path' => '/tmp/cache']]]], $config->all());
    }

    public function testArrayAccess(): void
    {
        $config = new Repository(['app' => ['name' => 'BF']]);

        self::assertTrue(isset($config['app.name']));
        self::assertSame('BF', $config['app.name']);
        self::assertNull($config['app.missing']);

        $config['app.name'] = 'Changed';
        self::assertSame('Changed', $config->get('app.name'));

        unset($config['app.name']);
        self::assertFalse($config->has('app.name'));
    }

    public function testLoadDirectoryAndRejectNonArrays(): void
    {
        $directory = sys_get_temp_dir().'/bf-config-'.bin2hex(random_bytes(4));
        mkdir($directory);

        try {
            file_put_contents($directory.'/app.php', "<?php return ['name' => 'Loaded'];\n");

            $config = new Repository();
            $config->load($directory);

            self::assertSame('Loaded', $config->get('app.name'));

            file_put_contents($directory.'/broken.php', "<?php return 'nope';\n");

            $this->expectException(RuntimeException::class);
            $config->load($directory);
        } finally {
            @unlink($directory.'/app.php');
            @unlink($directory.'/broken.php');
            @rmdir($directory);
        }
    }
}
