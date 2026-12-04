<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

interface HasTimeout
{
    public function timeout(): int;
}
