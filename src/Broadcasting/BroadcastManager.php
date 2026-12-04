<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Broadcasting;

use Closure;
use JsonException;

/**
 * Publishes messages and authorizes private channels.
 *
 * Channel patterns use braces for parameters: private-orders.{order} matches
 * private-orders.42 and passes "42" to the authorization callback.
 */
final class BroadcastManager implements Broadcaster
{
    /** @var array<string, Closure> */
    private array $channels = [];

    public function __construct(
        private readonly Broadcaster $broadcaster,
        private readonly int $timeout = 15,
        private readonly int $pollMs = 100,
    ) {
    }

    public function publish(string $channel, string $event, mixed $data = null): void
    {
        $this->broadcaster->publish($channel, $event, $data);
    }

    /**
     * @param  Closure(object, mixed ...): bool  $callback
     */
    public function channel(string $pattern, Closure $callback): void
    {
        $this->channels[$pattern] = $callback;
    }

    /**
     * A channel is public unless it starts with private- or presence-. Those
     * need a signed-in user and a matching authorization pattern.
     */
    public function authorize(string $channel, ?object $user): bool
    {
        $private = str_starts_with($channel, 'private-') || str_starts_with($channel, 'presence-');

        if (! $private) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        foreach ($this->channels as $pattern => $callback) {
            $parameters = $this->matchChannel($pattern, $channel);

            if ($parameters === null) {
                continue;
            }

            return (bool) $callback($user, ...$parameters);
        }

        return false;
    }

    /**
     * The Server-Sent Events body for a channel.
     *
     * The connection reads messages until one arrives or the timeout expires;
     * a client reconnects with Last-Event-ID and therefore never duplicates.
     */
    public function stream(string $channel, int $lastEventId = 0, ?int $timeout = null): string
    {
        if (! $this->broadcaster instanceof ReadsMessages) {
            throw new BroadcastingException('The configured broadcaster cannot be streamed.');
        }

        return (new SseStream(
            $this->broadcaster,
            $timeout ?? $this->timeout,
            $this->pollMs,
        ))->body($channel, $lastEventId);
    }

    /**
     * @return list<BroadcastMessage>
     */
    public function messages(string $channel, int $afterId = 0): array
    {
        if (! $this->broadcaster instanceof ReadsMessages) {
            throw new BroadcastingException('The configured broadcaster does not keep messages.');
        }

        return $this->broadcaster->messages($channel, $afterId);
    }

    public function broadcaster(): Broadcaster
    {
        return $this->broadcaster;
    }

    public function timeout(): int
    {
        return $this->timeout;
    }

    /**
     * @return list<string>|null Captured parameters, or null when it does not match.
     */
    private function matchChannel(string $pattern, string $channel): ?array
    {
        $segments = preg_split('/(\{[a-z_][a-z0-9_]*\})/i', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($segments === false) {
            return null;
        }

        $regex = '';

        foreach ($segments as $segment) {
            if (preg_match('/^\{[a-z_][a-z0-9_]*\}$/i', $segment) === 1) {
                $regex .= '([^/.]+)';

                continue;
            }

            $regex .= preg_quote($segment, '#');
        }

        if (preg_match('#^'.$regex.'$#', $channel, $matches) !== 1) {
            return null;
        }

        array_shift($matches);

        return array_values(array_map(static fn (mixed $value): string => (string) $value, $matches));
    }
}
