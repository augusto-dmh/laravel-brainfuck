<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Broadcasting;

/**
 * One published message, with the sequence id a client uses to resume.
 */
final class BroadcastMessage
{
    public function __construct(
        public readonly int $id,
        public readonly string $event,
        public readonly mixed $data,
        public readonly int $at,
    ) {
    }
}
