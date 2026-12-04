<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Schedule;

use Closure;
use DateTimeInterface;
use Laravel\Brainfuck\Queue\Job;

/**
 * The collection of scheduled events, usually built in app/schedule.php.
 */
final class Schedule
{
    /** @var list<Event> */
    private array $events = [];

    /**
     * @param  Closure(): mixed  $callback
     */
    public function call(Closure $callback): CallbackEvent
    {
        $event = new CallbackEvent($callback);
        $this->events[] = $event;

        return $event;
    }

    public function command(string $command): CommandEvent
    {
        $event = new CommandEvent($command);
        $this->events[] = $event;

        return $event;
    }

    public function job(Job $job, ?string $queue = null): JobEvent
    {
        $event = new JobEvent($job, $queue);
        $this->events[] = $event;

        return $event;
    }

    public function exec(string $command): ExecEvent
    {
        $event = new ExecEvent($command);
        $this->events[] = $event;

        return $event;
    }

    /**
     * @return list<Event>
     */
    public function events(): array
    {
        return $this->events;
    }

    /**
     * @return list<Event>
     */
    public function dueEvents(DateTimeInterface $now, ?string $timezone = null): array
    {
        return array_values(array_filter(
            $this->events,
            static fn (Event $event): bool => $event->isDue($now, $timezone),
        ));
    }
}
