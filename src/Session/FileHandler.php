<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Session;

use RuntimeException;

/**
 * A filesystem session handler for single-server deployments.
 */
final class FileHandler implements Handler
{
    public function __construct(
        private readonly string $path,
        private readonly int $lifetime = 7200,
    ) {
    }

    public function read(string $id): ?array
    {
        $file = $this->file($id);

        if (! is_file($file)) {
            return null;
        }

        $modified = @filemtime($file);

        if ($modified !== false && $this->lifetime > 0 && $modified + $this->lifetime < time()) {
            @unlink($file);

            return null;
        }

        $contents = @file_get_contents($file);

        if ($contents === false || $contents === '') {
            return null;
        }

        $data = @unserialize($contents, ['allowed_classes' => false]);

        if (! is_array($data)) {
            return null;
        }

        $attributes = [];

        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $attributes[$key] = $value;
            }
        }

        return $attributes;
    }

    public function write(string $id, array $data): void
    {
        if (! is_dir($this->path)) {
            mkdir($this->path, 0777, true);
        }

        $contents = serialize($data);

        if (file_put_contents($this->file($id), $contents, LOCK_EX) === false) {
            throw new RuntimeException('Unable to write the session file.');
        }
    }

    public function destroy(string $id): void
    {
        @unlink($this->file($id));
    }

    public function gc(int $lifetime): int
    {
        $files = glob($this->path.'/*');

        if ($files === false) {
            return 0;
        }

        $removed = 0;
        $threshold = time() - max(0, $lifetime);

        foreach ($files as $file) {
            if (! is_file($file)) {
                continue;
            }

            $modified = @filemtime($file);

            if ($modified !== false && $modified < $threshold && @unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }

    private function file(string $id): string
    {
        if (preg_match('/^[a-f0-9]{40}$/', $id) !== 1) {
            throw new RuntimeException('Invalid session identifier.');
        }

        return rtrim($this->path, '/\\').'/'.$id;
    }
}
