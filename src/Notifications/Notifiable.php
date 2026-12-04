<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Notifications;

use Laravel\Brainfuck\Database\ModelQuery;
use Laravel\Brainfuck\Foundation\Application;
use RuntimeException;

/**
 * Adds notify() and notification routing to an active-record model.
 *
 * @phpstan-ignore trait.unused
 */
trait Notifiable
{
    public function notify(Notification $notification): void
    {
        $this->sender()->send($this, $notification);
    }

    /**
     * Deliver a notification immediately, even when it implements ShouldQueue.
     */
    public function notifyNow(Notification $notification): void
    {
        $this->sender()->sendNow($this, $notification);
    }

    private function sender(): NotificationSender
    {
        $application = Application::instance();

        if ($application === null) {
            throw new RuntimeException('Notifications require a bootstrapped application.');
        }

        $sender = $application->make(NotificationSender::class);

        if (! $sender instanceof NotificationSender) {
            throw new RuntimeException('The notification sender could not be resolved.');
        }

        return $sender;
    }

    /**
     * Resolve a channel-specific route (for example a mail address override).
     */
    public function routeNotificationFor(string $channel): mixed
    {
        return null;
    }

    public function notifications(): ModelQuery
    {
        return DatabaseNotification::query()
            ->where('notifiable_type', static::class)
            ->where('notifiable_id', DatabaseNotification::notifiableId($this));
    }

    public function unreadNotifications(): ModelQuery
    {
        return $this->notifications()->whereNull('read_at');
    }

    public function unreadNotificationCount(): int
    {
        return $this->unreadNotifications()->count();
    }
}
