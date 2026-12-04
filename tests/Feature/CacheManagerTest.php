<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Cache\ArrayStore;
use Laravel\Brainfuck\Cache\CacheManager;
use Laravel\Brainfuck\Cache\DatabaseStore;
use Laravel\Brainfuck\Cache\FileStore;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Cache;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CacheManagerTest extends TestCase
{
    private string $basePath = '';

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-cache-app-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database', 0777, true);

        file_put_contents(
            $this->basePath.'/config/database.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => ['driver' => 'sqlite', 'database' => $this->basePath.'/database/database.sqlite'],
                ],
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/cache.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'array',
                'stores' => [
                    'array' => ['driver' => 'array'],
                    'file' => ['driver' => 'file', 'path' => $this->basePath.'/storage/framework/cache'],
                    'database' => ['driver' => 'database', 'table' => 'cache'],
                    'broken' => ['driver' => 'redis'],
                ],
                'prefix' => 'test_',
            ], true).";\n",
        );

        new Application($this->basePath);
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();
        Env::reset();

        if ($this->basePath !== '') {
            $this->deleteDirectory($this->basePath);
        }
    }

    public function testDefaultStoreAndFacadeProxy(): void
    {
        self::assertTrue(Cache::put('key', 'value'));
        self::assertSame('value', Cache::get('key'));
        self::assertTrue(Cache::has('key'));
        self::assertSame(1, Cache::increment('counter'));
        self::assertSame(0, Cache::decrement('counter'));

        self::assertSame('fallback', cache('missing', 'fallback'));
        self::assertSame('value', cache('key'));

        $manager = cache();
        self::assertInstanceOf(CacheManager::class, $manager);
        self::assertSame('array', $manager->defaultStore());
    }

    public function testNamedStoresResolveTheirDrivers(): void
    {
        $manager = Cache::application()->make(CacheManager::class);
        self::assertInstanceOf(CacheManager::class, $manager);

        self::assertInstanceOf(ArrayStore::class, $manager->driver('array'));
        self::assertInstanceOf(FileStore::class, $manager->driver('file'));
        self::assertInstanceOf(DatabaseStore::class, $manager->driver('database'));
    }

    public function testRepositoriesAreReusedPerStore(): void
    {
        $manager = Cache::application()->make(CacheManager::class);
        self::assertInstanceOf(CacheManager::class, $manager);

        self::assertSame($manager->store('array'), $manager->store('array'));
        self::assertNotSame($manager->store('array'), $manager->store('file'));
    }

    public function testFileStoreWritesUnderTheApplicationStoragePath(): void
    {
        $manager = Cache::application()->make(CacheManager::class);
        self::assertInstanceOf(CacheManager::class, $manager);

        $manager->store('file')->put('disk', 'value');

        self::assertSame('value', $manager->store('file')->get('disk'));
        self::assertDirectoryExists($this->basePath.'/storage/framework/cache');
    }

    public function testDatabaseStoreUsesTheCacheTable(): void
    {
        Cache::application()->db()->schema()->create('cache', function (\Laravel\Brainfuck\Database\Schema\Blueprint $table): void {
            $table->string('key')->unique();
            $table->text('value');
            $table->integer('expiration');
        });

        $manager = Cache::application()->make(CacheManager::class);
        self::assertInstanceOf(CacheManager::class, $manager);

        $store = $manager->store('database');
        self::assertTrue($store->put('db', ['tape' => 'cells']));
        self::assertSame(['tape' => 'cells'], $store->get('db'));
        self::assertSame(2, $store->increment('counter', 2));
        self::assertSame(2, Cache::application()->db()->table('cache')->count());

        self::assertTrue($store->flush());
        self::assertFalse($store->has('db'));
    }

    public function testUnknownDriversAreRejected(): void
    {
        $manager = cache();
        self::assertInstanceOf(CacheManager::class, $manager);

        $this->expectException(RuntimeException::class);
        $manager->store('broken');
    }

    private function deleteDirectory(string $path): void
    {
        $items = scandir($path);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $full = $path.'/'.$item;

            if (is_dir($full)) {
                $this->deleteDirectory($full);

                continue;
            }

            @unlink($full);
        }

        @rmdir($path);
    }
}
