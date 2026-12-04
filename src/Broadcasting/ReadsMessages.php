<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Broadcasting;

/**
 * A broadcaster that can replay the messages of a channel.
 */
interface ReadsMessages
{
    /**
     * @return list<BroadcastMessage> Messages published after the given id.
     */
    public function messages(string $channel, int $afterId = 0): array;
}
