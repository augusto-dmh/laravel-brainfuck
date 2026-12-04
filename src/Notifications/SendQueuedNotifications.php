<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Notifications;

use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Queue\HandlesFailures;
use Laravel\Brainfuck\Queue\HasMaxTries;
use Laravel\Brainfuck\Queue\HasTimeout;
use Laravel\Brainfuck\Queue\Job;
use RuntimeException;
use Throwable;

/**
 * Delivers a queued notification in the worker process.
 */
final class SendQueuedNotifications implements Job, HasMaxTries, HasTimeout, HandlesFailures
{
    public function __construct(
        private readonly object $notifiable,
        private readonly Notification $notification,
    ) {
    }

    public function handle(): void
    {
        $this->sender()->sendNow($this->notifiable, $this->notification);
    }

    public function maxTries(): int
    {
        return $this->notification instanceof ShouldQueue
            ? max(1, $this->notification->queueMaxTries())
            : 1;
    }

    public function timeout(): int
    {
        return $this->notification instanceof ShouldQueue
            ? max(0, $this->notification->queueTimeout())
            : 0;
    }

    public function failed(Throwable $exception): void
    {
        if (! method_exists($this->notification, 'failed')) {
            return;
        }

        $this->notification->failed($this->notifiable, $exception);
    }

    private function sender(): NotificationSender
    {
        $application = Application::instance();

        if ($application === null) {
            throw new RuntimeException('Queued notifications require a bootstrapped application.');
        }

        $sender = $application->make(NotificationSender::class);

        if (! $sender instanceof NotificationSender) {
            throw new RuntimeException('The notification sender could not be resolved.');
        }

        return $sender;
    }
}
