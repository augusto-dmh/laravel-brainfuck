<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http;

use InvalidArgumentException;
use RuntimeException;

/**
 * An uploaded file, independent of PHP's superglobals.
 */
final class UploadedFile
{
    public function __construct(
        private readonly string $originalName,
        private readonly string $tempPath,
        private readonly int $error = UPLOAD_ERR_OK,
        private readonly ?int $reportedSize = null,
        private readonly ?string $clientMimeType = null,
    ) {
    }

    /**
     * @param array<string, mixed> $file
     */
    public static function fromArray(array $file): self
    {
        $name = $file['name'] ?? '';
        $temp = $file['tmp_name'] ?? '';
        $error = $file['error'] ?? UPLOAD_ERR_OK;
        $size = $file['size'] ?? null;
        $type = $file['type'] ?? null;

        if (! is_string($name) || ! is_string($temp) || ! is_int($error)) {
            throw new InvalidArgumentException('The uploaded file array is malformed.');
        }

        return new self(
            $name,
            $temp,
            $error,
            is_int($size) ? $size : null,
            is_string($type) && $type !== '' ? $type : null,
        );
    }

    /**
     * Build a real temporary file for tests and CLI tools.
     */
    public static function fake(string $name, string $contents = ''): self
    {
        $temp = tempnam(sys_get_temp_dir(), 'bf-upload-');

        if ($temp === false) {
            throw new RuntimeException('Unable to create a temporary upload.');
        }

        file_put_contents($temp, $contents);

        return new self($name, $temp, UPLOAD_ERR_OK, strlen($contents));
    }

    public function getClientOriginalName(): string
    {
        return $this->originalName;
    }

    public function getClientOriginalExtension(): string
    {
        return strtolower(pathinfo($this->originalName, PATHINFO_EXTENSION));
    }

    public function getClientMimeType(): ?string
    {
        return $this->clientMimeType;
    }

    public function getSize(): int
    {
        if ($this->tempPath !== '' && is_file($this->tempPath)) {
            $size = @filesize($this->tempPath);

            if ($size !== false) {
                return $size;
            }
        }

        return $this->reportedSize ?? 0;
    }

    public function getError(): int
    {
        return $this->error;
    }

    public function isValid(): bool
    {
        return $this->error === UPLOAD_ERR_OK && $this->tempPath !== '' && is_file($this->tempPath);
    }

    public function mimeType(): string
    {
        if ($this->isValid() && function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            if ($finfo !== false) {
                $mime = finfo_file($finfo, $this->tempPath);
                finfo_close($finfo);

                if (is_string($mime) && $mime !== '') {
                    return $mime;
                }
            }
        }

        return $this->clientMimeType ?? 'application/octet-stream';
    }

    public function extension(): string
    {
        $extension = $this->getClientOriginalExtension();

        if ($extension !== '') {
            return $extension;
        }

        return match ($this->mimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'text/plain' => 'txt',
            default => '',
        };
    }

    /**
     * Move the uploaded file into a directory, optionally renaming it.
     */
    public function moveTo(string $directory, ?string $name = null): string
    {
        if (! $this->isValid()) {
            throw new RuntimeException('The uploaded file is not valid.');
        }

        if (! is_dir($directory) && ! @mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException("Unable to create upload directory [{$directory}].");
        }

        $name ??= basename($this->originalName);
        $name = basename($name);

        if ($name === '' || $name === '.' || $name === '..') {
            throw new InvalidArgumentException('The uploaded file needs a safe name.');
        }

        $destination = rtrim(str_replace('\\', '/', $directory), '/').'/'.$name;

        $moved = is_uploaded_file($this->tempPath)
            ? move_uploaded_file($this->tempPath, $destination)
            : @rename($this->tempPath, $destination);

        if (! $moved) {
            throw new RuntimeException("Unable to move the uploaded file to [{$destination}].");
        }

        return $destination;
    }

    public function getPathname(): string
    {
        return $this->tempPath;
    }
}
