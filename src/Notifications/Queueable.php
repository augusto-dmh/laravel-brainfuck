<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Notifications;

/**
 * Default queue options for a notification that implements ShouldQueue.
 *
 * @phpstan-ignore trait.unused
 */
trait Queueable
{
    private int $notificationDelay = 0;

    private ?string $notificationQueue = null;

    private int $notificationMaxTries = 3;

    private int $notificationTimeout = 60;

    public function delay(int $seconds): static
    {
        $this->notificationDelay = max(0, $seconds);

        return $this;
    }

    public function onQueue(?string $queue): static
    {
        $this->notificationQueue = $queue === '' ? null : $queue;

        return $this;
    }

    public function tries(int $tries): static
    {
        $this->notificationMaxTries = max(1, $tries);

        return $this;
    }

    public function timeout(int $seconds): static
    {
        $this->notificationTimeout = max(0, $seconds);

        return $this;
    }

    public function queueDelay(): int
    {
        return $this->notificationDelay;
    }

    public function queueName(): ?string
    {
        return $this->notificationQueue;
    }

    public function queueMaxTries(): int
    {
        return $this->notificationMaxTries;
    }

    public function queueTimeout(): int
    {
        return $this->notificationTimeout;
    }
}
