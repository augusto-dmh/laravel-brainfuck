<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Mail\Transports;

use Laravel\Brainfuck\Mail\Message;
use Laravel\Brainfuck\Mail\MimeMessage;
use Laravel\Brainfuck\Mail\Transport;
use RuntimeException;

/**
 * Writes the full MIME document to a log file instead of sending it.
 */
final class LogTransport implements Transport
{
    private readonly string $path;

    public function __construct(string $path)
    {
        $this->path = $path;

        $directory = dirname($this->path);

        if (! is_dir($directory) && ! @mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException("Unable to create the mail log directory [{$directory}].");
        }
    }

    public function send(Message $message): void
    {
        $message->assertSendable();

        $links = $this->links($message);

        $entry = '['.date('Y-m-d H:i:s').'] Mail sent'.PHP_EOL
            .'To: '.implode(', ', $message->recipients()).PHP_EOL
            .'Subject: '.$message->subjectLine().PHP_EOL;

        if ($links !== []) {
            $entry .= 'Links: '.implode(' ', $links).PHP_EOL;
        }

        $entry .= str_repeat('-', 60).PHP_EOL
            .MimeMessage::render($message).PHP_EOL
            .str_repeat('=', 60).PHP_EOL;

        if (@file_put_contents($this->path, $entry, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException("Unable to write the mail log [{$this->path}].");
        }
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @return list<string>
     */
    private function links(Message $message): array
    {
        $matches = [];
        preg_match_all('#https?://[^\s"\'<>]+#', $message->textBody().' '.$message->htmlBody(), $matches);

        return array_values(array_unique($matches[0]));
    }
}
