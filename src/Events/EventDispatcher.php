<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Events;

use Closure;
use Laravel\Brainfuck\Broadcasting\Broadcaster;
use Laravel\Brainfuck\Broadcasting\ShouldBroadcast;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Queue\QueueManager;

/**
 * Dispatches events to closures, listener classes, wildcard patterns and
 * subscribers.
 *
 * A listener class either defines handle() or is invokable. A listener that
 * implements ShouldQueue is pushed onto the queue as a CallQueuedListener. An
 * event that implements ShouldBroadcast is published to its channels after the
 * synchronous listeners ran.
 */
final class EventDispatcher
{
    /** @var array<string, list<callable|string>> */
    private array $listeners = [];

    public function __construct(
        private readonly Application $application,
        private readonly ?Broadcaster $broadcaster = null,
    ) {
    }

    /**
     * @param  string|list<string>  $events
     */
    public function listen(string|array $events, callable|string $listener): void
    {
        foreach (is_string($events) ? [$events] : $events as $event) {
            $this->listeners[$event][] = $listener;
        }
    }

    public function subscribe(object $subscriber): void
    {
        if (! method_exists($subscriber, 'subscribe')) {
            throw new EventException('The subscriber ['.$subscriber::class.'] has no subscribe() method.');
        }

        $subscriber->subscribe($this);
    }

    /**
     * Dispatch an event and return it; a string event returns its name.
     */
    public function dispatch(object|string $event, mixed $payload = null): mixed
    {
        $name = is_object($event) ? $event::class : $event;

        foreach ($this->listenersFor($name) as [$listener, $wildcard]) {
            $this->invoke($listener, $name, $event, $payload, $wildcard);
        }

        if (is_object($event) && $event instanceof ShouldBroadcast) {
            $this->broadcast($event);
        }

        return $event;
    }

    /**
     * Dispatch until a listener returns something other than null.
     */
    public function until(object|string $event, mixed $payload = null): mixed
    {
        $name = is_object($event) ? $event::class : $event;

        foreach ($this->listenersFor($name) as [$listener, $wildcard]) {
            $result = $this->invoke($listener, $name, $event, $payload, $wildcard);

            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }

    public function hasListeners(string $event): bool
    {
        return $this->listenersFor($event) !== [];
    }

    /**
     * Forget every listener for an exact event name.
     */
    public function forget(string $event): void
    {
        unset($this->listeners[$event]);
    }

    public function flush(): void
    {
        $this->listeners = [];
    }

    /**
     * @return list<array{0: callable|string, 1: bool}>
     */
    private function listenersFor(string $eventName): array
    {
        $listeners = [];

        foreach ($this->eventNames($eventName) as $name) {
            foreach ($this->listeners[$name] ?? [] as $listener) {
                $listeners[] = [$listener, false];
            }
        }

        foreach ($this->listeners as $pattern => $registered) {
            if (! str_contains((string) $pattern, '*') || ! $this->matches((string) $pattern, $eventName)) {
                continue;
            }

            foreach ($registered as $listener) {
                $listeners[] = [$listener, true];
            }
        }

        return $listeners;
    }

    /**
     * @return list<string> The event name, its parents and its interfaces.
     */
    private function eventNames(string $eventName): array
    {
        if (! class_exists($eventName)) {
            return [$eventName];
        }

        $names = [$eventName];

        foreach (class_parents($eventName) ?: [] as $parent) {
            $names[] = $parent;
        }

        foreach (class_implements($eventName) ?: [] as $interface) {
            $names[] = $interface;
        }

        return $names;
    }

    private function matches(string $pattern, string $eventName): bool
    {
        $regex = '#^'.str_replace('\*', '.*', preg_quote($pattern, '#')).'$#';

        return preg_match($regex, $eventName) === 1;
    }

    private function invoke(
        callable|string $listener,
        string $eventName,
        object|string $event,
        mixed $payload,
        bool $wildcard,
    ): mixed {
        if (is_string($listener)) {
            return $this->invokeObject($this->resolve($listener), $listener, $eventName, $event, $payload, $wildcard);
        }

        if (is_array($listener)) {
            $target = $listener[0];
            $method = $listener[1];

            if (is_string($target)) {
                $instance = $this->resolve($target);

                return $instance->{$method}(...$this->arguments($eventName, $event, $payload, $wildcard));
            }
        }

        return $listener(...$this->arguments($eventName, $event, $payload, $wildcard));
    }

    private function invokeObject(
        object $instance,
        string $class,
        string $eventName,
        object|string $event,
        mixed $payload,
        bool $wildcard,
    ): mixed {
        if ($instance instanceof ShouldQueue) {
            $this->queueListener($class, $eventName, $event, $payload);

            return null;
        }

        if (method_exists($instance, 'handle')) {
            return $instance->handle(...$this->arguments($eventName, $event, $payload, $wildcard));
        }

        if (is_callable($instance)) {
            return $instance(...$this->arguments($eventName, $event, $payload, $wildcard));
        }

        throw new EventException("The listener [{$class}] has neither handle() nor __invoke().");
    }

    /**
     * @return list<mixed>
     */
    private function arguments(string $eventName, object|string $event, mixed $payload, bool $wildcard): array
    {
        return $wildcard ? [$eventName, $event, $payload] : [$event, $payload];
    }

    private function resolve(string $class): object
    {
        $instance = $this->application->make($class);

        if (! is_object($instance)) {
            throw new EventException("The listener [{$class}] could not be resolved to an object.");
        }

        return $instance;
    }

    private function queueListener(string $class, string $eventName, object|string $event, mixed $payload): void
    {
        $queue = $this->application->make(QueueManager::class);

        if (! $queue instanceof QueueManager) {
            throw new EventException('Queued listeners require the queue manager.');
        }

        $queue->push(new CallQueuedListener($class, $event, $payload));
    }

    private function broadcast(object $event): void
    {
        if (! $event instanceof ShouldBroadcast || $this->broadcaster === null) {
            return;
        }

        $name = method_exists($event, 'broadcastAs') ? (string) $event->broadcastAs() : $event::class;

        foreach ($event->broadcastOn() as $channel) {
            $this->broadcaster->publish($channel, $name, $event->broadcastWith());
        }
    }
}
