<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Schedule;

use Closure;

/**
 * A scheduled callback.
 */
final class CallbackEvent extends Event
{
    /**
     * @param  Closure(): mixed  $callback
     */
    public function __construct(private readonly Closure $callback)
    {
        parent::__construct('Closure');
    }

    public function callback(): Closure
    {
        return $this->callback;
    }
}
