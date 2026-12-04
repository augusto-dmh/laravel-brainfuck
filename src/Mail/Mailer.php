<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Mail;

/**
 * Sends mailables and raw messages through a transport, applying the
 * configured default sender when a message does not set one.
 */
final class Mailer
{
    public function __construct(
        private readonly Transport $transport,
        private readonly ?string $fromAddress = null,
        private readonly ?string $fromName = null,
    ) {
    }

    public function to(string $address, ?string $name = null): PendingMail
    {
        return (new PendingMail($this))->to($address, $name);
    }

    public function cc(string $address, ?string $name = null): PendingMail
    {
        return (new PendingMail($this))->cc($address, $name);
    }

    public function bcc(string $address, ?string $name = null): PendingMail
    {
        return (new PendingMail($this))->bcc($address, $name);
    }

    public function send(Mailable $mailable): void
    {
        $this->sendMessage($mailable->render());
    }

    public function sendMessage(Message $message): void
    {
        if (! $message->hasFrom() && $this->fromAddress !== null) {
            $message = $message->from($this->fromAddress, $this->fromName);
        }

        $message->assertSendable();

        $this->transport->send($message);
    }

    public function transport(): Transport
    {
        return $this->transport;
    }
}
