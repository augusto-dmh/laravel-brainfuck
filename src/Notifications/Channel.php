<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Notifications;

/**
 * A delivery channel turns a notification into a side effect for a notifiable.
 */
interface Channel
{
    public function send(object $notifiable, Notification $notification): void;
}
