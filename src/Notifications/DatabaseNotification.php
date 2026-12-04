<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Notifications;

use DateTimeImmutable;
use Laravel\Brainfuck\Database\Model;

/**
 * A persisted notification for the database channel.
 *
 * @property string $id
 * @property string $type
 * @property string $notifiable_type
 * @property string $notifiable_id
 * @property array<string, mixed> $data
 * @property DateTimeImmutable|null $read_at
 */
final class DatabaseNotification extends Model
{
    protected string $table = 'notifications';

    protected bool $incrementing = false;

    /** @var list<string> */
    protected array $fillable = [
        'id',
        'type',
        'notifiable_type',
        'notifiable_id',
        'data',
        'read_at',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'data' => 'array',
        'read_at' => 'datetime',
    ];

    public function isRead(): bool
    {
        return $this->getAttribute('read_at') !== null;
    }

    public function markAsRead(): void
    {
        if ($this->isRead()) {
            return;
        }

        $this->setAttribute('read_at', new DateTimeImmutable());
        $this->save();
    }

    public function markAsUnread(): void
    {
        if (! $this->isRead()) {
            return;
        }

        $this->setAttribute('read_at', null);
        $this->save();
    }

    public static function unreadCount(object $notifiable): int
    {
        return self::query()
            ->where('notifiable_type', $notifiable::class)
            ->where('notifiable_id', self::notifiableId($notifiable))
            ->whereNull('read_at')
            ->count();
    }

    public static function notifiableId(object $notifiable): string
    {
        if (method_exists($notifiable, 'getKey')) {
            return (string) $notifiable->getKey();
        }

        if (method_exists($notifiable, 'getAuthIdentifier')) {
            return (string) $notifiable->getAuthIdentifier();
        }

        return spl_object_hash($notifiable);
    }
}
