<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Broadcasting;

use JsonException;

/**
 * Formats channel messages as a Server-Sent Events body.
 *
 * The response is bounded: it ends when a message is delivered or the timeout
 * expires. EventSource reconnects automatically and sends Last-Event-ID, so a
 * bounded response still behaves as a stream without holding a PHP worker
 * forever.
 */
final class SseStream
{
    public function __construct(
        private readonly ReadsMessages $source,
        private readonly int $timeoutSeconds = 15,
        private readonly int $pollMs = 100,
    ) {
        if ($this->pollMs < 1) {
            throw new BroadcastingException('The SSE poll interval must be at least one millisecond.');
        }
    }

    public function body(string $channel, int $lastEventId = 0): string
    {
        $deadline = microtime(true) + max(0, $this->timeoutSeconds);
        $messages = $this->source->messages($channel, $lastEventId);
        $body = '';

        while (true) {
            foreach ($messages as $message) {
                $body .= $this->format($message);
            }

            if ($body !== '' || microtime(true) >= $deadline) {
                break;
            }

            usleep($this->pollMs * 1000);
            $messages = $this->source->messages($channel, $lastEventId);
        }

        return $body === '' ? ": keep-alive\n\n" : $body;
    }

    private function format(BroadcastMessage $message): string
    {
        try {
            $data = json_encode(
                $message->data,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
        } catch (JsonException $exception) {
            throw new BroadcastingException('The message payload cannot be encoded: '.$exception->getMessage(), 0, $exception);
        }

        return 'id: '.$message->id.PHP_EOL
            .'event: '.$message->event.PHP_EOL
            .'data: '.$data.PHP_EOL
            .PHP_EOL;
    }
}
