<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Broadcasting;

/**
 * Publishes messages to a channel.
 */
interface Broadcaster
{
    public function publish(string $channel, string $event, mixed $data = null): void;
}
