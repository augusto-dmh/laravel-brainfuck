<?php

declare(strict_types=1);

use Laravel\Brainfuck\Support\Env;

return [
    'timeout' => (int) Env::get('HTTP_TIMEOUT', '30'),
];
