<?php

declare(strict_types=1);

use Laravel\Brainfuck\Support\Env;

return [
    'driver' => Env::get('HASH_DRIVER', 'bcrypt'),
    'bcrypt' => [
        'rounds' => Env::int('BCRYPT_ROUNDS', 12),
    ],
    'argon' => [
        'memory' => Env::int('ARGON_MEMORY', 65536),
        'time' => Env::int('ARGON_TIME', 4),
        'threads' => Env::int('ARGON_THREADS', 1),
    ],
];
