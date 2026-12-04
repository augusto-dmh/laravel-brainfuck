<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Notifications;

use InvalidArgumentException;
use Laravel\Brainfuck\Mail\MailManager;
use Laravel\Brainfuck\Notifications\Channels\DatabaseChannel;
use Laravel\Brainfuck\Notifications\Channels\MailChannel;
use Laravel\Brainfuck\Queue\QueueManager;
use LogicException;

/**
 * Resolves channels and delivers a notification once per channel.
 *
 * Notifications that implement ShouldQueue are pushed onto the queue; every
 * other notification is delivered in the current process.
 */
final class NotificationSender
{
    /** @var array<string, Channel> */
    private array $channels = [];

    public function __construct(
        private readonly MailManager $mail,
        private readonly ?QueueManager $queue = null,
    ) {
        $this->channels = [
            'mail' => new MailChannel($mail),
            'database' => new DatabaseChannel(),
        ];
    }

    public function send(object $notifiable, Notification $notification): void
    {
        if ($notification instanceof ShouldQueue) {
            $this->queue($notifiable, $notification);

            return;
        }

        $this->sendNow($notifiable, $notification);
    }

    public function sendNow(object $notifiable, Notification $notification): void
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

    private function queue(object $notifiable, Notification $notification): void
    {
        if (! $notification instanceof ShouldQueue) {
            throw new LogicException('Only notifications that implement ShouldQueue can be queued.');
        }

        if ($this->queue === null) {
            throw new LogicException('Queued notifications require a queue manager.');
        }

        $job = new SendQueuedNotifications($notifiable, $notification);

        if ($notification->queueDelay() > 0) {
            $this->queue->later($notification->queueDelay(), $job, $notification->queueName());

            return;
        }

        $this->queue->push($job, $notification->queueName());
    }
}
