<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Broadcasting;

use JsonException;

/**
 * An append-only channel log on disk.
 *
 * Each line is one JSON message; the line number is the message id. A web
 * process and a queue worker can therefore talk without a broker service, and
 * a client can resume from its last id after a reconnect.
 */
final class FileBroadcaster implements Broadcaster, ReadsMessages
{
    public function __construct(private readonly string $directory)
    {
    }

    public function publish(string $channel, string $event, mixed $data = null): void
    {
        $path = $this->path($channel);

        $this->ensureDirectory();

        try {
            $line = json_encode(
                ['event' => $event, 'data' => $data, 'at' => time()],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
        } catch (JsonException $exception) {
            throw new BroadcastingException('The broadcast payload cannot be encoded: '.$exception->getMessage(), 0, $exception);
        }

        if (@file_put_contents($path, $line.PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
            throw new BroadcastingException("Unable to append to the broadcast channel [{$channel}].");
        }
    }

    /**
     * @return list<BroadcastMessage>
     */
    public function messages(string $channel, int $afterId = 0): array
    {
        $path = $this->path($channel);

        if (! is_file($path)) {
            return [];
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            throw new BroadcastingException("Unable to read the broadcast channel [{$channel}].");
        }

        $messages = [];

        foreach ($lines as $index => $line) {
            $id = $index + 1;

            if ($id <= $afterId) {
                continue;
            }

            $decoded = json_decode($line, true);

            if (! is_array($decoded)) {
                continue;
            }

            $messages[] = new BroadcastMessage(
                $id,
                is_string($decoded['event'] ?? null) ? $decoded['event'] : 'message',
                $decoded['data'] ?? null,
                is_int($decoded['at'] ?? null) ? $decoded['at'] : 0,
            );
        }

        return $messages;
    }

    public function directory(): string
    {
        return $this->directory;
    }

    private function path(string $channel): string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/', $channel) !== 1) {
            throw new BroadcastingException(
                "The channel name [{$channel}] is invalid; use letters, digits, dots, dashes and underscores.",
            );
        }

        return $this->directory.'/'.sha1($channel).'.log';
    }

    private function ensureDirectory(): void
    {
        if (is_dir($this->directory)) {
            return;
        }

        if (! @mkdir($this->directory, 0777, true) && ! is_dir($this->directory)) {
            throw new BroadcastingException("Unable to create the broadcast directory [{$this->directory}].");
        }
    }
}
