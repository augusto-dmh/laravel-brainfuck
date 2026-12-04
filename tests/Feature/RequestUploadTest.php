<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\UploadedFile;
use Laravel\Brainfuck\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

final class RequestUploadTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/bf-request-uploads-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $this->deleteDirectory($this->directory);
    }

    public function testRequestExposesFilesAlongsideInput(): void
    {
        $file = UploadedFile::fake('avatar.png', 'png-bytes');
        $request = Request::create('POST', '/upload', ['Content-Type' => 'multipart/form-data'], '', ['avatar' => $file]);

        self::assertTrue($request->hasFile('avatar'));
        self::assertFalse($request->hasFile('missing'));
        self::assertSame($file, $request->file('avatar'));
        self::assertNull($request->file('missing'));
        self::assertSame(['avatar' => $file], $request->files());
        self::assertSame($file, $request->input('avatar'));
        self::assertSame($file, $request->all()['avatar'] ?? null);
    }

    public function testValidateAcceptsFileImageAndMimeRules(): void
    {
        $png = UploadedFile::fake('pixel.png', (string) base64_decode(self::PNG, true));
        $text = UploadedFile::fake('notes.txt', 'plain text');
        $request = Request::create('POST', '/upload', ['Content-Type' => 'multipart/form-data'], '', [
            'image' => $png,
            'attachment' => $text,
        ]);

        $validated = $request->validate([
            'image' => 'required|file|image|mimes:png|max:100',
            'attachment' => 'required|file|mimes:txt|max:100',
        ]);

        self::assertSame($png, $validated['image']);
        self::assertSame($text, $validated['attachment']);
    }

    public function testFileValidationRejectsWrongTypesAndOversizedFiles(): void
    {
        $png = UploadedFile::fake('pixel.png', (string) base64_decode(self::PNG, true));
        $big = UploadedFile::fake('big.txt', str_repeat('a', 4096));
        $request = Request::create('POST', '/upload', ['Content-Type' => 'multipart/form-data'], '', [
            'image' => $png,
            'big' => $big,
        ]);

        try {
            $request->validate([
                'image' => 'file|mimes:jpg',
                'big' => 'file|max:1',
            ]);
            self::fail('Expected validation to fail.');
        } catch (ValidationException $exception) {
            self::assertSame('The image must be a file of type: jpg.', $exception->errors()['image'][0] ?? null);
            self::assertSame('The big field may not be greater than 1.', $exception->errors()['big'][0] ?? null);
        }

        $invalid = Request::create('POST', '/upload', [], '', [
            'broken' => new UploadedFile('broken.txt', '', UPLOAD_ERR_NO_FILE),
        ]);

        self::assertFalse($invalid->file('broken')?->isValid());

        try {
            $invalid->validate(['broken' => 'nullable|file']);
            self::fail('Expected the invalid upload to fail validation.');
        } catch (ValidationException $exception) {
            self::assertSame('The broken must be a valid uploaded file.', $exception->errors()['broken'][0] ?? null);
        }
    }

    public function testFromGlobalsNormalizesFlatAndNestedUploads(): void
    {
        $oldFiles = $_FILES;
        $oldPost = $_POST;
        $oldServer = $_SERVER;
        $oldGet = $_GET;
        $oldCookie = $_COOKIE;

        $first = tempnam(sys_get_temp_dir(), 'bf-up-');
        $second = tempnam(sys_get_temp_dir(), 'bf-up-');
        self::assertIsString($first);
        self::assertIsString($second);
        file_put_contents($first, 'one');
        file_put_contents($second, 'two');

        try {
            $_FILES = [
                'avatar' => [
                    'name' => 'avatar.txt',
                    'tmp_name' => $first,
                    'size' => 3,
                    'error' => UPLOAD_ERR_OK,
                    'type' => 'text/plain',
                ],
                'gallery' => [
                    'name' => ['one.txt', 'two.txt'],
                    'tmp_name' => [$first, $second],
                    'size' => [3, 3],
                    'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
                    'type' => ['text/plain', 'text/plain'],
                ],
            ];
            $_POST = ['_token' => 'csrf-token', 'note' => 'hello'];
            $_SERVER = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/upload'];
            $_GET = [];
            $_COOKIE = [];

            $request = Request::fromGlobals();

            self::assertSame('avatar.txt', $request->file('avatar')?->getClientOriginalName());
            self::assertTrue($request->hasFile('gallery.0'));
            self::assertIsArray($request->files()['gallery'] ?? null);
            self::assertCount(2, $request->files()['gallery'] ?? []);
            self::assertSame('csrf-token', $request->input('_token'));
            self::assertSame('hello', $request->input('note'));
        } finally {
            $_FILES = $oldFiles;
            $_POST = $oldPost;
            $_SERVER = $oldServer;
            $_GET = $oldGet;
            $_COOKIE = $oldCookie;
            @unlink($first);
            @unlink($second);
        }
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
