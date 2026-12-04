<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Mail\Transports;

use Laravel\Brainfuck\Mail\Message;
use Laravel\Brainfuck\Mail\Transport;

/**
 * Keeps every sent message in memory: ideal for tests and local previews.
 */
final class ArrayTransport implements Transport
{
    /** @var list<Message> */
    private array $messages = [];

    public function send(Message $message): void
    {
        $message->assertSendable();

        $this->messages[] = $message;
    }

    /**
     * @return list<Message>
     */
    public function messages(): array
    {
        return $this->messages;
    }

    public function flush(): void
    {
        $this->messages = [];
    }
}
