<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Mail;

use InvalidArgumentException;

/**
 * An immutable-ish email message. Every fluent method clones the message so a
 * PendingMail can safely reuse a base message for multiple recipients.
 */
final class Message
{
    /** @var array<string, string|null> */
    private array $to = [];

    /** @var array<string, string|null> */
    private array $cc = [];

    /** @var array<string, string|null> */
    private array $bcc = [];

    private ?string $fromAddress = null;

    private ?string $fromName = null;

    private string $subject = '';

    private string $html = '';

    private string $text = '';

    /** @var array<string, string> */
    private array $headers = [];

    public function from(string $address, ?string $name = null): self
    {
        $clone = clone $this;
        $clone->fromAddress = self::email($address);
        $clone->fromName = self::line($name);

        return $clone;
    }

    public function to(string $address, ?string $name = null): self
    {
        $clone = clone $this;
        $clone->to[self::email($address)] = self::line($name);

        return $clone;
    }

    public function cc(string $address, ?string $name = null): self
    {
        $clone = clone $this;
        $clone->cc[self::email($address)] = self::line($name);

        return $clone;
    }

    public function bcc(string $address, ?string $name = null): self
    {
        $clone = clone $this;
        $clone->bcc[self::email($address)] = self::line($name);

        return $clone;
    }

    public function subject(string $subject): self
    {
        $clone = clone $this;
        $clone->subject = self::line($subject) ?? '';

        return $clone;
    }

    public function html(string $html): self
    {
        $clone = clone $this;
        $clone->html = $html;

        return $clone;
    }

    public function text(string $text): self
    {
        $clone = clone $this;
        $clone->text = $text;

        return $clone;
    }

    public function header(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers[self::headerName($name)] = self::line($value) ?? '';

        return $clone;
    }

    public function hasFrom(): bool
    {
        return $this->fromAddress !== null;
    }

    /**
     * @return array<string, string|null>
     */
    public function toRecipients(): array
    {
        return $this->to;
    }

    /**
     * @return array<string, string|null>
     */
    public function ccRecipients(): array
    {
        return $this->cc;
    }

    /**
     * @return array<string, string|null>
     */
    public function bccRecipients(): array
    {
        return $this->bcc;
    }

    public function fromAddress(): ?string
    {
        return $this->fromAddress;
    }

    public function fromName(): ?string
    {
        return $this->fromName;
    }

    public function subjectLine(): string
    {
        return $this->subject;
    }

    public function htmlBody(): string
    {
        return $this->html;
    }

    public function textBody(): string
    {
        return $this->text;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return array_keys($this->to + $this->cc + $this->bcc);
    }

    public function assertSendable(): void
    {
        if ($this->fromAddress === null) {
            throw new InvalidArgumentException('A mail message needs a sender.');
        }

        if ($this->recipients() === []) {
            throw new InvalidArgumentException('A mail message needs at least one recipient.');
        }

        if ($this->subject === '') {
            throw new InvalidArgumentException('A mail message needs a subject.');
        }

        if ($this->html === '' && $this->text === '') {
            throw new InvalidArgumentException('A mail message needs an HTML or text body.');
        }
    }

    private static function email(string $address): string
    {
        $address = trim($address);

        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException("Invalid email address [{$address}].");
        }

        return $address;
    }

    private static function headerName(string $name): string
    {
        if (preg_match('/^[A-Za-z0-9-]+$/', $name) !== 1) {
            throw new InvalidArgumentException("Invalid mail header name [{$name}].");
        }

        return $name;
    }

    private static function line(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (str_contains($value, "\r") || str_contains($value, "\n")) {
            throw new InvalidArgumentException('Mail headers may not contain line breaks.');
        }

        return $value;
    }
}
