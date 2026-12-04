<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Notifications;

use InvalidArgumentException;
use Laravel\Brainfuck\Mail\MailManager;
use Laravel\Brainfuck\Notifications\Channels\DatabaseChannel;
use Laravel\Brainfuck\Notifications\Channels\MailChannel;

/**
 * Resolves channels and delivers a notification once per channel.
 */
final class NotificationSender
{
    /** @var array<string, Channel> */
    private array $channels = [];

    public function __construct(private readonly MailManager $mail)
    {
        $this->channels = [
            'mail' => new MailChannel($mail),
            'database' => new DatabaseChannel(),
        ];
    }

    public function send(object $notifiable, Notification $notification): void
    {
        foreach ($notification->via($notifiable) as $name) {
            $this->channel($name)->send($notifiable, $notification);
        }
    }

    public function channel(string $name): Channel
    {
        if (! isset($this->channels[$name])) {
            throw new InvalidArgumentException("Notification channel [{$name}] is not supported.");
        }

        return $this->channels[$name];
    }

    /**
     * Register a custom channel at runtime.
     */
    public function extend(string $name, Channel $channel): void
    {
        $this->channels[$name] = $channel;
    }
}
