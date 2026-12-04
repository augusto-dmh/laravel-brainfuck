<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Filesystem;

use Laravel\Brainfuck\Foundation\Application;
use RuntimeException;

/**
 * Resolves configured filesystem disks.
 */
final class FilesystemManager
{
    /** @var array<string, Filesystem> */
    private array $disks = [];

    public function __construct(private readonly Application $application)
    {
    }

    public function disk(?string $name = null): Filesystem
    {
        $name ??= $this->defaultDisk();

        if (isset($this->disks[$name])) {
            return $this->disks[$name];
        }

        $config = $this->application->config()->get('filesystems.disks.'.$name);
        $config = is_array($config) ? $config : [];

        if ($config === []) {
            throw new RuntimeException("Filesystem disk [{$name}] is not configured.");
        }

        $driver = $config['driver'] ?? 'local';

        if ($driver !== 'local') {
            throw new RuntimeException("Unsupported filesystem driver [{$driver}].");
        }

        $root = $config['root'] ?? null;

        if (! is_string($root) || $root === '') {
            throw new RuntimeException("Filesystem disk [{$name}] has no root.");
        }

        $url = $config['url'] ?? null;

        return $this->disks[$name] = new Filesystem(
            $this->absolute($root),
            is_string($url) && $url !== '' ? $url : null,
        );
    }

    public function defaultDisk(): string
    {
        $name = $this->application->config()->get('filesystems.default', 'local');

        return is_string($name) && $name !== '' ? $name : 'local';
    }

    public function forgetDisk(?string $name = null): void
    {
        unset($this->disks[$name ?? $this->defaultDisk()]);
    }

    private function absolute(string $root): string
    {
        $normalized = str_replace('\\', '/', $root);

        if (preg_match('#^([A-Za-z]:|/)#', $normalized) === 1) {
            return $normalized;
        }

        return $this->application->basePath($normalized);
    }
}
