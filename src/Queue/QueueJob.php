<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

/**
 * A reserved job popped from a queue.
 */
final class QueueJob
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private readonly string $id,
        private readonly string $queue,
        private readonly array $payload,
        private readonly int $attempts,
        private readonly ?int $reservedAt,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function queue(): string
    {
        return $this->queue;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }

    public function displayName(): string
    {
        return JobPayload::displayName($this->payload);
    }

    public function attempts(): int
    {
        return $this->attempts;
    }

    public function maxTries(): int
    {
        return JobPayload::maxTries($this->payload);
    }

    public function timeout(): int
    {
        return JobPayload::timeout($this->payload);
    }

    public function reservedAt(): ?int
    {
        return $this->reservedAt;
    }

    public function fire(): void
    {
        JobPayload::restore($this->payload)->handle();
    }
}
