<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Notifications\Channels;

use InvalidArgumentException;
use Laravel\Brainfuck\Mail\MailManager;
use Laravel\Brainfuck\Notifications\Channel;
use Laravel\Brainfuck\Notifications\Notification;

/**
 * Delivers a notification through the configured mailer.
 *
 * The notification supplies the message; when it has no recipients the
 * channel resolves one from the notifiable (route, email attribute or
 * getEmailForPasswordReset()).
 */
final class MailChannel implements Channel
{
    public function __construct(private readonly MailManager $mail)
    {
    }

    public function send(object $notifiable, Notification $notification): void
    {
        $message = $notification->toMail($notifiable);

        if ($message->toRecipients() === []) {
            $message = $message->to($this->recipient($notifiable, $notification));
        }

        $this->mail->mailer()->sendMessage($message);
    }

    private function recipient(object $notifiable, Notification $notification): string
    {
        if (method_exists($notifiable, 'routeNotificationForMail')) {
            $route = $notifiable->routeNotificationForMail($notification);
        } elseif (method_exists($notifiable, 'routeNotificationFor')) {
            $route = $notifiable->routeNotificationFor('mail');
        } else {
            $route = null;
        }

        if (is_string($route) && $route !== '') {
            return $route;
        }

        if (method_exists($notifiable, 'getAttribute')) {
            $email = $notifiable->getAttribute('email');
        } else {
            $attributes = get_object_vars($notifiable);
            $email = $attributes['email'] ?? null;
        }

        if (is_string($email) && $email !== '') {
            return $email;
        }

        throw new InvalidArgumentException(
            'The notifiable ['.$notifiable::class.'] has no mail address for the notification.',
        );
    }
}
