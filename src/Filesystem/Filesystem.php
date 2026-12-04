<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Filesystem;

use InvalidArgumentException;
use RuntimeException;

/**
 * A local filesystem rooted at a directory.
 *
 * Paths are always relative to the root; absolute paths, NUL bytes and `..`
 * segments are rejected so a request cannot walk out of its disk.
 */
final class Filesystem
{
    private readonly string $root;

    public function __construct(string $root, private readonly ?string $url = null)
    {
        $this->root = rtrim(str_replace('\\', '/', $root), '/');

        if ($this->root === '') {
            throw new InvalidArgumentException('A filesystem root may not be empty.');
        }
    }

    public function root(): string
    {
        return $this->root;
    }

    public function exists(string $path): bool
    {
        return file_exists($this->path($path));
    }

    public function missing(string $path): bool
    {
        return ! $this->exists($path);
    }

    public function isFile(string $path): bool
    {
        return is_file($this->path($path));
    }

    public function isDirectory(string $path): bool
    {
        return is_dir($this->path($path));
    }

    public function get(string $path): string
    {
        $absolute = $this->path($path);
        $contents = @file_get_contents($absolute);

        if ($contents === false) {
            throw new RuntimeException("Unable to read file [{$path}].");
        }

        return $contents;
    }

    public function put(string $path, string $contents): bool
    {
        $absolute = $this->path($path);
        $this->ensureDirectory(dirname($absolute));

        if (@file_put_contents($absolute, $contents, LOCK_EX) === false) {
            throw new RuntimeException("Unable to write file [{$path}].");
        }

        return true;
    }

    public function prepend(string $path, string $contents): bool
    {
        return $this->put($path, $contents.($this->exists($path) ? $this->get($path) : ''));
    }

    public function append(string $path, string $contents): bool
    {
        return $this->put($path, ($this->exists($path) ? $this->get($path) : '').$contents);
    }

    public function delete(string $path): bool
    {
        $this->assertNotRoot($path);
        $absolute = $this->path($path);

        if (is_file($absolute) || is_link($absolute)) {
            return @unlink($absolute);
        }

        if (! is_dir($absolute)) {
            return true;
        }

        return $this->deleteDirectoryContents($absolute) && @rmdir($absolute);
    }

    public function makeDirectory(string $path): bool
    {
        return $this->ensureDirectory($this->path($path));
    }

    public function deleteDirectory(string $path): bool
    {
        $this->assertNotRoot($path);
        $absolute = $this->path($path);

        if (! is_dir($absolute)) {
            return true;
        }

        return $this->deleteDirectoryContents($absolute) && @rmdir($absolute);
    }

    /**
     * @return list<string>
     */
    public function files(string $directory = ''): array
    {
        $absolute = $directory === '' ? $this->root : $this->path($directory);

        if (! is_dir($absolute)) {
            return [];
        }

        $files = [];
        $items = scandir($absolute) ?: [];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $full = $absolute.'/'.$item;

            if (is_file($full)) {
                $files[] = $this->relative($full);
            }
        }

        sort($files);

        return $files;
    }

    /**
     * @return list<string>
     */
    public function allFiles(string $directory = ''): array
    {
        $absolute = $directory === '' ? $this->root : $this->path($directory);

        if (! is_dir($absolute)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($absolute, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY,
        );

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile()) {
                $files[] = $this->relative(str_replace('\\', '/', $file->getPathname()));
            }
        }

        sort($files);

        return $files;
    }

    /**
     * @return list<string>
     */
    public function directories(string $directory = ''): array
    {
        $absolute = $directory === '' ? $this->root : $this->path($directory);

        if (! is_dir($absolute)) {
            return [];
        }

        $directories = [];
        $items = scandir($absolute) ?: [];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            if (is_dir($absolute.'/'.$item)) {
                $directories[] = $this->relative($absolute.'/'.$item);
            }
        }

        sort($directories);

        return $directories;
    }

    public function size(string $path): int
    {
        $size = @filesize($this->path($path));

        if ($size === false) {
            throw new RuntimeException("Unable to size file [{$path}].");
        }

        return $size;
    }

    public function lastModified(string $path): int
    {
        $time = @filemtime($this->path($path));

        if ($time === false) {
            throw new RuntimeException("Unable to stat file [{$path}].");
        }

        return $time;
    }

    public function copy(string $from, string $to): bool
    {
        $destination = $this->path($to);
        $this->ensureDirectory(dirname($destination));

        if (! @copy($this->path($from), $destination)) {
            throw new RuntimeException("Unable to copy [{$from}] to [{$to}].");
        }

        return true;
    }

    public function move(string $from, string $to): bool
    {
        $source = $this->path($from);
        $destination = $this->path($to);
        $this->ensureDirectory(dirname($destination));

        if (@rename($source, $destination)) {
            return true;
        }

        if (! @copy($source, $destination)) {
            throw new RuntimeException("Unable to move [{$from}] to [{$to}].");
        }

        return @unlink($source);
    }

    public function url(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        $base = $this->url === null ? '' : rtrim($this->url, '/');

        return $base.'/'.$path;
    }

    private function path(string $path): string
    {
        if (str_contains($path, "\0")) {
            throw new InvalidArgumentException('A filesystem path may not contain NUL bytes.');
        }

        $path = str_replace('\\', '/', trim($path));
        $path = ltrim($path, '/');

        if (preg_match('/^[A-Za-z]:/', $path) === 1) {
            throw new InvalidArgumentException('A filesystem path must be relative to its disk.');
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                throw new InvalidArgumentException('A filesystem path may not walk above its disk root.');
            }

            $segments[] = $segment;
        }

        if ($segments === []) {
            throw new InvalidArgumentException('A filesystem path may not be empty or target the disk root.');
        }

        return $this->root.'/'.implode('/', $segments);
    }

    private function relative(string $absolute): string
    {
        return ltrim(substr($absolute, strlen($this->root)), '/');
    }

    private function assertNotRoot(string $path): void
    {
        $segments = array_filter(
            explode('/', str_replace('\\', '/', $path)),
            static fn (string $segment): bool => $segment !== '' && $segment !== '.',
        );

        if ($segments === []) {
            throw new InvalidArgumentException('Refusing to delete the filesystem root.');
        }
    }

    private function ensureDirectory(string $directory): bool
    {
        if (is_dir($directory)) {
            return true;
        }

        if (! @mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException("Unable to create directory [{$directory}].");
        }

        return true;
    }

    private function deleteDirectoryContents(string $absolute): bool
    {
        $items = scandir($absolute) ?: [];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $full = $absolute.'/'.$item;

            if (is_dir($full) && ! is_link($full)) {
                $this->deleteDirectoryContents($full);
                @rmdir($full);

                continue;
            }

            @unlink($full);
        }

        return true;
    }
}
