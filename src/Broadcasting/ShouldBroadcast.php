<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Broadcasting;

/**
 * An event that is published to its channels after the synchronous listeners.
 */
interface ShouldBroadcast
{
    /**
     * @return list<string>
     */
    public function broadcastOn(): array;

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array;
}
