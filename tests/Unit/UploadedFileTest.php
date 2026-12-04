<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Http\UploadedFile;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class UploadedFileTest extends TestCase
{
    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/bf-uploads-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $this->deleteDirectory($this->directory);
    }

    public function testFakeFilesExposeTheirMetadata(): void
    {
        $file = UploadedFile::fake('Tape Notes.TXT', 'eight cells');

        self::assertTrue($file->isValid());
        self::assertSame('Tape Notes.TXT', $file->getClientOriginalName());
        self::assertSame('txt', $file->getClientOriginalExtension());
        self::assertSame('txt', $file->extension());
        self::assertSame(11, $file->getSize());
        self::assertSame(UPLOAD_ERR_OK, $file->getError());
        self::assertSame('text/plain', $file->mimeType());
        self::assertFileExists($file->getPathname());
    }

    public function testMoveToUsesASafeNameAndReturnsTheDestination(): void
    {
        $file = UploadedFile::fake('../../evil.txt', 'payload');
        $source = $file->getPathname();

        $destination = $file->moveTo($this->directory.'/nested', 'renamed.txt');

        self::assertSame($this->directory.'/nested/renamed.txt', $destination);
        self::assertSame('payload', file_get_contents($destination));
        self::assertFileDoesNotExist($source);
    }

    public function testMoveToKeepsTheBaseNameByDefault(): void
    {
        $file = UploadedFile::fake('folder/avatar.png', 'png');
        $destination = $file->moveTo($this->directory);

        self::assertSame($this->directory.'/avatar.png', $destination);
    }

    public function testInvalidUploadsCannotBeMoved(): void
    {
        $file = new UploadedFile('broken.txt', '', UPLOAD_ERR_NO_FILE);

        self::assertFalse($file->isValid());

        $this->expectException(RuntimeException::class);
        $file->moveTo($this->directory);
    }

    public function testFromArrayBuildsAnUpload(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'bf-upload-');
        self::assertIsString($temp);
        file_put_contents($temp, 'hello');

        $file = UploadedFile::fromArray([
            'name' => 'hello.txt',
            'tmp_name' => $temp,
            'size' => 5,
            'error' => UPLOAD_ERR_OK,
            'type' => 'text/plain',
        ]);

        self::assertTrue($file->isValid());
        self::assertSame('hello', file_get_contents($file->getPathname()));

        @unlink($temp);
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
