<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Events\EventDispatcher;

/**
 * @method static void listen(string|array<int, string> $events, callable|string $listener)
 * @method static void subscribe(object $subscriber)
 * @method static mixed dispatch(object|string $event, mixed $payload = null)
 * @method static mixed until(object|string $event, mixed $payload = null)
 * @method static bool hasListeners(string $event)
 * @method static void forget(string $event)
 * @method static void flush()
 */
final class Event extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return EventDispatcher::class;
    }
}
