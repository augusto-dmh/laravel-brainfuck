<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Broadcasting\BroadcastManager;

/**
 * @method static void publish(string $channel, string $event, mixed $data = null)
 * @method static void channel(string $pattern, \Closure $callback)
 * @method static bool authorize(string $channel, object|null $user)
 * @method static string stream(string $channel, int $lastEventId = 0, int|null $timeout = null)
 * @method static list<\Laravel\Brainfuck\Broadcasting\BroadcastMessage> messages(string $channel, int $afterId = 0)
 * @method static \Laravel\Brainfuck\Broadcasting\Broadcaster broadcaster()
 */
final class Broadcast extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return BroadcastManager::class;
    }
}
