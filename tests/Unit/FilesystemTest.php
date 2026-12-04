<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use InvalidArgumentException;
use Laravel\Brainfuck\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FilesystemTest extends TestCase
{
    private string $root = '';

    private Filesystem $disk;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/bf-files-'.bin2hex(random_bytes(4));
        $this->disk = new Filesystem($this->root, 'https://example.com/storage');
    }

    protected function tearDown(): void
    {
        $this->disk->deleteDirectory('nested');
        $this->deleteDirectory($this->root);
    }

    public function testPutGetAndMetadata(): void
    {
        self::assertFalse($this->disk->exists('app/readme.txt'));
        self::assertTrue($this->disk->missing('app/readme.txt'));

        self::assertTrue($this->disk->put('app/readme.txt', 'tape'));
        self::assertTrue($this->disk->append('app/readme.txt', ' cells'));
        self::assertTrue($this->disk->prepend('app/readme.txt', 'eight '));

        self::assertTrue($this->disk->exists('app/readme.txt'));
        self::assertTrue($this->disk->isFile('app/readme.txt'));
        self::assertFalse($this->disk->isDirectory('app/readme.txt'));
        self::assertSame('eight tape cells', $this->disk->get('app/readme.txt'));
        self::assertSame(16, $this->disk->size('app/readme.txt'));
        self::assertGreaterThan(time() - 60, $this->disk->lastModified('app/readme.txt'));
    }

    public function testDirectoriesAndListings(): void
    {
        $this->disk->put('a.txt', 'a');
        $this->disk->put('nested/b.txt', 'b');
        $this->disk->put('nested/deeper/c.txt', 'c');
        $this->disk->makeDirectory('empty');
        $this->disk->makeDirectory('empty/deeper');

        self::assertSame(['a.txt'], $this->disk->files());
        self::assertSame(['a.txt', 'nested/b.txt', 'nested/deeper/c.txt'], $this->disk->allFiles());
        self::assertSame(['empty', 'nested'], $this->disk->directories());
        self::assertSame(['nested/b.txt'], $this->disk->files('nested'));
    }

    public function testCopyMoveAndDelete(): void
    {
        $this->disk->put('source.txt', 'data');

        self::assertTrue($this->disk->copy('source.txt', 'copies/copy.txt'));
        self::assertSame('data', $this->disk->get('copies/copy.txt'));

        self::assertTrue($this->disk->move('copies/copy.txt', 'moved.txt'));
        self::assertFalse($this->disk->exists('copies/copy.txt'));
        self::assertSame('data', $this->disk->get('moved.txt'));

        self::assertTrue($this->disk->delete('source.txt'));
        self::assertFalse($this->disk->exists('source.txt'));

        $this->disk->put('nested/one.txt', '1');
        $this->disk->put('nested/deeper/two.txt', '2');
        self::assertTrue($this->disk->deleteDirectory('nested'));
        self::assertFalse($this->disk->exists('nested'));
    }

    public function testUrlsAreRelativeToTheDiskUrl(): void
    {
        self::assertSame('https://example.com/storage/avatars/one.png', $this->disk->url('/avatars/one.png'));

        $plain = new Filesystem($this->root);
        self::assertSame('/avatars/one.png', $plain->url('avatars/one.png'));
    }

    public function testReadingAMissingFileThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->disk->get('missing.txt');
    }

    public function testPathTraversalIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->disk->put('../escape.txt', 'nope');
    }

    public function testAbsolutePathsNulBytesAndRootDeletesAreRejected(): void
    {
        foreach (['C:/Windows/win.ini', "app\0file", '..', ''] as $path) {
            try {
                $this->disk->put($path, 'nope');
                self::fail("Path [{$path}] should have been rejected.");
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $this->disk->delete('.');
    }

    private function deleteDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $items = scandir($path) ?: [];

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
