<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Events;

use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Queue\Job;

/**
 * Runs a listener that implements ShouldQueue in a worker.
 */
final class CallQueuedListener implements Job
{
    public function __construct(
        private readonly string $listener,
        private readonly object|string $event,
        private readonly mixed $payload = null,
    ) {
    }

    public function handle(): void
    {
        $application = Application::instance();

        if ($application === null) {
            throw new EventException('Queued listeners require a bootstrapped application.');
        }

        $instance = $application->make($this->listener);

        if (! is_object($instance)) {
            throw new EventException("The listener [{$this->listener}] could not be resolved to an object.");
        }

        if (method_exists($instance, 'handle')) {
            $instance->handle($this->event, $this->payload);

            return;
        }

        if (is_callable($instance)) {
            $instance($this->event, $this->payload);

            return;
        }

        throw new EventException("The listener [{$this->listener}] has neither handle() nor __invoke().");
    }
}
