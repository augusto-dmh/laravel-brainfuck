<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Mail;

use InvalidArgumentException;

/**
 * A reusable, fluent mail message. Recipients are collected as an
 * address => name map and every setter returns a clone.
 */
abstract class Mailable
{
    private ?string $subjectLine = null;

    private ?string $htmlBody = null;

    private ?string $textBody = null;

    /** @var array<string, string|null> */
    private array $to = [];

    /** @var array<string, string|null> */
    private array $cc = [];

    /** @var array<string, string|null> */
    private array $bcc = [];

    /** @var array<string, string> */
    private array $headers = [];

    abstract protected function build(): void;

    public function subject(string $subject): static
    {
        $this->subjectLine = $subject;

        return $this;
    }

    public function html(string $html): static
    {
        $this->htmlBody = $html;

        return $this;
    }

    public function text(string $text): static
    {
        $this->textBody = $text;

        return $this;
    }

    public function header(string $name, string $value): static
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function to(string $address, ?string $name = null): static
    {
        $this->to[$address] = $name;

        return $this;
    }

    public function cc(string $address, ?string $name = null): static
    {
        $this->cc[$address] = $name;

        return $this;
    }

    public function bcc(string $address, ?string $name = null): static
    {
        $this->bcc[$address] = $name;

        return $this;
    }

    public function render(): Message
    {
        $this->reset();

        $this->build();

        if ($this->subjectLine === null || trim($this->subjectLine) === '') {
            throw new InvalidArgumentException('A mailable must define a subject in build().');
        }

        if ($this->htmlBody === null && $this->textBody === null) {
            throw new InvalidArgumentException('A mailable must define an HTML or text body in build().');
        }

        $message = (new Message())->subject($this->subjectLine);

        if ($this->htmlBody !== null) {
            $message = $message->html($this->htmlBody);
        }

        if ($this->textBody !== null) {
            $message = $message->text($this->textBody);
        }

        foreach ($this->to as $address => $name) {
            $message = $message->to($address, $name);
        }

        foreach ($this->cc as $address => $name) {
            $message = $message->cc($address, $name);
        }

        foreach ($this->bcc as $address => $name) {
            $message = $message->bcc($address, $name);
        }

        foreach ($this->headers as $name => $value) {
            $message = $message->header($name, $value);
        }

        return $message;
    }

    private function reset(): void
    {
        $this->subjectLine = null;
        $this->htmlBody = null;
        $this->textBody = null;
        $this->to = [];
        $this->cc = [];
        $this->bcc = [];
        $this->headers = [];
    }
}
