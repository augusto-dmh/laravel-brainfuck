<?php

declare(strict_types=1);

namespace App\Events;

use Laravel\Brainfuck\Broadcasting\ShouldBroadcast;

/**
 * A note was published; pages listening on the notes channel receive it.
 */
final class NotePublished implements ShouldBroadcast
{
    public function __construct(
        public readonly int $id,
        public readonly string $body,
    ) {
    }

    /**
     * @return list<string>
     */
    public function broadcastOn(): array
    {
        return ['notes'];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return ['id' => $this->id, 'body' => $this->body];
    }

    public function broadcastAs(): string
    {
        return 'note.published';
    }
}
