<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Cache\ArrayStore;
use Laravel\Brainfuck\Cache\FileStore;
use Laravel\Brainfuck\Cache\Repository;
use PHPUnit\Framework\TestCase;

final class CacheTest extends TestCase
{
    private string $path = '';

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir().'/bf-cache-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->path.'/*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        @rmdir($this->path);
    }

    public function testArrayStoreReadsWritesAndForgets(): void
    {
        $store = new ArrayStore();

        self::assertNull($store->get('missing'));
        self::assertSame('fallback', $store->get('missing', 'fallback'));
        self::assertFalse($store->has('name'));

        self::assertTrue($store->put('name', 'Augusto'));
        self::assertTrue($store->has('name'));
        self::assertSame('Augusto', $store->get('name'));

        self::assertTrue($store->forget('name'));
        self::assertFalse($store->has('name'));

        $store->put('one', 1);
        $store->put('two', 2);
        self::assertTrue($store->flush());
        self::assertFalse($store->has('one'));
        self::assertFalse($store->has('two'));
    }

    public function testArrayStoreDistinguishesNullFromMissing(): void
    {
        $store = new ArrayStore();
        $store->put('nullable', null);

        self::assertTrue($store->has('nullable'));
        self::assertNull($store->get('nullable', 'fallback'));
    }

    public function testArrayStoreExpiresWithTheClock(): void
    {
        $now = 1000;
        $store = new ArrayStore(static function () use (&$now): int {
            return $now;
        });

        $store->put('short', 'value', 10);
        self::assertSame('value', $store->get('short'));

        $now = 1010;
        self::assertNull($store->get('short'));
        self::assertFalse($store->has('short'));
    }

    public function testArrayStoreIncrementsAndDecrements(): void
    {
        $store = new ArrayStore();

        self::assertSame(1, $store->increment('counter'));
        self::assertSame(3, $store->increment('counter', 2));
        self::assertSame(2, $store->decrement('counter'));
        self::assertSame(-1, $store->decrement('missing'));
        self::assertSame(0, $store->increment('text', 0));
    }

    public function testFileStorePersistsAcrossInstances(): void
    {
        $store = new FileStore($this->path);
        self::assertTrue($store->put('key', ['tape' => true]));
        self::assertTrue($store->has('key'));

        $other = new FileStore($this->path);
        self::assertSame(['tape' => true], $other->get('key'));

        self::assertTrue($other->forget('key'));
        self::assertNull($store->get('key'));
    }

    public function testFileStoreExpiresWithTheClock(): void
    {
        $now = 2000;
        $clock = static function () use (&$now): int {
            return $now;
        };
        $store = new FileStore($this->path, $clock);

        $store->put('short', 'value', 5);
        self::assertSame('value', $store->get('short'));

        $now = 2005;
        self::assertNull($store->get('short'));

        $store->put('forever', 'value');
        $now = 999999;
        self::assertSame('value', $store->get('forever'));
    }

    public function testFileStoreIncrementsUnderALock(): void
    {
        $store = new FileStore($this->path);

        self::assertSame(1, $store->increment('counter'));
        self::assertSame(3, $store->increment('counter', 2));
        self::assertSame(2, $store->decrement('counter'));
    }

    public function testFileStoreFlushRemovesEveryEntry(): void
    {
        $store = new FileStore($this->path);
        $store->put('a', 1);
        $store->put('b', 2);

        self::assertTrue($store->flush());
        self::assertSame([], glob($this->path.'/*.cache') ?: []);
    }

    public function testFileStoreRejectsCorruptFiles(): void
    {
        $store = new FileStore($this->path);
        $store->put('key', 'value');

        $files = glob($this->path.'/*.cache') ?: [];
        self::assertCount(1, $files);
        file_put_contents($files[0], 'not-a-serialized-value');

        self::assertNull($store->get('key'));
        self::assertFileDoesNotExist($files[0]);
    }

    public function testRepositoryAppliesThePrefix(): void
    {
        $store = new ArrayStore();
        $repository = new Repository($store, 'app_');

        $repository->put('key', 'value');

        self::assertSame('value', $repository->get('key'));
        self::assertSame('value', $store->get('app_key'));
        self::assertTrue($repository->has('key'));
        self::assertTrue($repository->missing('other'));
    }

    public function testRepositoryRememberOnlyRunsTheCallbackOnce(): void
    {
        $repository = new Repository(new ArrayStore());
        $calls = 0;
        $callback = static function () use (&$calls): string {
            $calls++;

            return 'computed';
        };

        self::assertSame('computed', $repository->remember('key', 60, $callback));
        self::assertSame('computed', $repository->remember('key', 60, $callback));
        self::assertSame(1, $calls);

        self::assertSame('computed', $repository->rememberForever('forever', $callback));
        self::assertSame('computed', $repository->pull('key'));
        self::assertFalse($repository->has('key'));
    }

    public function testRepositoryAddOnlyStoresMissingKeys(): void
    {
        $repository = new Repository(new ArrayStore());

        self::assertTrue($repository->add('key', 'first'));
        self::assertFalse($repository->add('key', 'second'));
        self::assertSame('first', $repository->get('key'));
    }

    public function testRepositoryZeroTtlForgetsInsteadOfStoring(): void
    {
        $repository = new Repository(new ArrayStore());
        $repository->put('key', 'value');

        self::assertTrue($repository->put('key', 'new', 0));
        self::assertFalse($repository->has('key'));
    }

    public function testRepositoryIncrementsWithThePrefix(): void
    {
        $store = new ArrayStore();
        $repository = new Repository($store, 'app_');

        self::assertSame(1, $repository->increment('counter'));
        self::assertSame(1, $store->get('app_counter'));

        self::assertSame(0, $repository->decrement('counter'));
    }
}
