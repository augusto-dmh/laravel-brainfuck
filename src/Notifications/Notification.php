<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Notifications;

use Laravel\Brainfuck\Mail\Message;
use Laravel\Brainfuck\Support\Str;
use LogicException;

/**
 * A notification describes one or more delivery channels and renders the
 * payload each channel needs. The sender owns the actual delivery.
 */
abstract class Notification
{
    private ?string $identifier = null;

    /**
     * Channels this notification should be delivered through.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function id(): string
    {
        return $this->identifier ??= Str::uuid();
    }

    public function toMail(object $notifiable): Message
    {
        throw new LogicException(static::class.' does not support the mail channel.');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        throw new LogicException(static::class.' does not support the database channel.');
    }
}
