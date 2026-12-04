<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Filesystem\Filesystem;
use Laravel\Brainfuck\Filesystem\FilesystemManager;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Support\Facades\Storage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FilesystemManagerTest extends TestCase
{
    private string $basePath = '';

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-storage-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);

        file_put_contents(
            $this->basePath.'/config/filesystems.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'local',
                'disks' => [
                    'local' => [
                        'driver' => 'local',
                        'root' => $this->basePath.'/storage/app',
                        'url' => null,
                    ],
                    'relative' => [
                        'driver' => 'local',
                        'root' => 'storage/relative',
                    ],
                    'public' => [
                        'driver' => 'local',
                        'root' => $this->basePath.'/public/storage',
                        'url' => 'https://example.com/storage',
                    ],
                    'broken' => [
                        'driver' => 's3',
                        'root' => $this->basePath.'/broken',
                    ],
                ],
            ], true).";\n",
        );

        new Application($this->basePath);
    }

    protected function tearDown(): void
    {
        Facade::flush();
        Application::flush();
        Env::reset();

        if ($this->basePath !== '') {
            $this->deleteDirectory($this->basePath);
        }
    }

    public function testDefaultAndNamedDisks(): void
    {
        $manager = Storage::application()->make(FilesystemManager::class);
        self::assertInstanceOf(FilesystemManager::class, $manager);

        self::assertSame('local', $manager->defaultDisk());
        self::assertInstanceOf(Filesystem::class, $manager->disk());
        self::assertSame($this->basePath.'/storage/app', $manager->disk()->root());
        self::assertSame($this->basePath.'/public/storage', $manager->disk('public')->root());
        self::assertSame('https://example.com/storage/one.txt', $manager->disk('public')->url('one.txt'));
    }

    public function testRelativeRootsResolveAgainstTheApplication(): void
    {
        $manager = Storage::application()->make(FilesystemManager::class);
        self::assertInstanceOf(FilesystemManager::class, $manager);

        self::assertSame($this->basePath.'/storage/relative', $manager->disk('relative')->root());
    }

    public function testDisksAreReusedAndCanBeForgotten(): void
    {
        $manager = Storage::application()->make(FilesystemManager::class);
        self::assertInstanceOf(FilesystemManager::class, $manager);

        self::assertSame($manager->disk('local'), $manager->disk('local'));
        $manager->forgetDisk('local');
        self::assertNotSame($manager->disk('local'), $manager->disk('public'));
    }

    public function testFacadeWritesThroughTheDefaultDisk(): void
    {
        self::assertTrue(Storage::disk()->put('notes/tape.txt', 'cells'));
        self::assertSame('cells', Storage::disk()->get('notes/tape.txt'));
        self::assertSame(['notes/tape.txt'], Storage::disk()->allFiles());
    }

    public function testUnknownDiskAndDriverAreRejected(): void
    {
        $manager = Storage::application()->make(FilesystemManager::class);
        self::assertInstanceOf(FilesystemManager::class, $manager);

        try {
            $manager->disk('missing');
            self::fail('Expected an unknown disk exception.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        }

        $this->expectException(RuntimeException::class);
        $manager->disk('broken');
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
