<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Mail;

/**
 * The contract every mail backend implements.
 */
interface Transport
{
    public function send(Message $message): void;
}
