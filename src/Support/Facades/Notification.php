<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Notifications\NotificationSender;

/**
 * @method static void send(object $notifiable, \Laravel\Brainfuck\Notifications\Notification $notification)
 * @method static void sendNow(object $notifiable, \Laravel\Brainfuck\Notifications\Notification $notification)
 * @method static \Laravel\Brainfuck\Notifications\Channel channel(string $name)
 * @method static void extend(string $name, \Laravel\Brainfuck\Notifications\Channel $channel)
 */
final class Notification extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return NotificationSender::class;
    }
}
