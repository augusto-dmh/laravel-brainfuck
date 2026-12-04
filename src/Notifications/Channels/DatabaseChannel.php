<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Notifications\Channels;

use Laravel\Brainfuck\Notifications\Channel;
use Laravel\Brainfuck\Notifications\DatabaseNotification;
use Laravel\Brainfuck\Notifications\Notification;

/**
 * Stores a notification row for the notifiable.
 */
final class DatabaseChannel implements Channel
{
    public function send(object $notifiable, Notification $notification): void
    {
        DatabaseNotification::create([
            'id' => $notification->id(),
            'type' => $notification::class,
            'notifiable_type' => $notifiable::class,
            'notifiable_id' => DatabaseNotification::notifiableId($notifiable),
            'data' => $notification->toDatabase($notifiable),
            'read_at' => null,
        ]);
    }
}
