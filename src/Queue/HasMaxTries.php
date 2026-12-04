<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

interface HasMaxTries
{
    public function maxTries(): int;
}
