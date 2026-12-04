<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Mail;

/**
 * Collects recipients before sending one or more messages.
 */
final class PendingMail
{
    /** @var array<string, string|null> */
    private array $to = [];

    /** @var array<string, string|null> */
    private array $cc = [];

    /** @var array<string, string|null> */
    private array $bcc = [];

    public function __construct(private readonly Mailer $mailer)
    {
    }

    public function to(string $address, ?string $name = null): self
    {
        $this->to[$address] = $name;

        return $this;
    }

    public function cc(string $address, ?string $name = null): self
    {
        $this->cc[$address] = $name;

        return $this;
    }

    public function bcc(string $address, ?string $name = null): self
    {
        $this->bcc[$address] = $name;

        return $this;
    }

    public function send(Mailable $mailable): void
    {
        $this->mailer->sendMessage($this->apply($mailable->render()));
    }

    public function sendMessage(Message $message): void
    {
        $this->mailer->sendMessage($this->apply($message));
    }

    private function apply(Message $message): Message
    {
        foreach ($this->to as $address => $name) {
            $message = $message->to($address, $name);
        }

        foreach ($this->cc as $address => $name) {
            $message = $message->cc($address, $name);
        }

        foreach ($this->bcc as $address => $name) {
            $message = $message->bcc($address, $name);
        }

        return $message;
    }
}
