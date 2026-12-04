<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support;

use RuntimeException;

/**
 * An advisory, process-owned file lock.
 *
 * The lock is an flock() on a file, so the operating system releases it when
 * the holder exits, even after a crash. There is no stale-lock timeout to
 * tune, and two processes cannot both acquire it.
 */
final class FileLock
{
    /** @var resource|null */
    private $handle;

    /** @param resource $handle */
    private function __construct($handle)
    {
        $this->handle = $handle;
    }

    public static function acquire(string $path): ?self
    {
        $directory = dirname($path);

        if (! is_dir($directory) && ! @mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException("Unable to create the lock directory [{$directory}].");
        }

        $handle = @fopen($path, 'c+');

        if ($handle === false) {
            return null;
        }

        if (! @flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        ftruncate($handle, 0);
        fwrite($handle, (string) getmypid());
        fflush($handle);

        return new self($handle);
    }

    public function release(): void
    {
        if ($this->handle === null) {
            return;
        }

        flock($this->handle, LOCK_UN);
        fclose($this->handle);

        $this->handle = null;
    }

    public function __destruct()
    {
        $this->release();
    }
}
