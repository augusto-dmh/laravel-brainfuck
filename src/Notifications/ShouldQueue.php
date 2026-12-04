<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Notifications;

/**
 * Marks a notification that should be delivered by a queue worker.
 *
 * Use it with the Queueable trait: the sender pushes a SendQueuedNotifications
 * job and the worker delivers the channels later.
 */
interface ShouldQueue
{
    public function queueDelay(): int;

    public function queueName(): ?string;

    public function queueMaxTries(): int;

    public function queueTimeout(): int;
}
