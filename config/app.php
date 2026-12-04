<?php

declare(strict_types=1);

use Laravel\Brainfuck\Support\Env;

return [
    'name' => Env::get('APP_NAME', 'Laravel Brainfuck'),
    'env' => Env::get('APP_ENV', 'production'),
    'debug' => Env::bool('APP_DEBUG', false),
    'url' => Env::get('APP_URL', 'http://localhost'),
    'key' => Env::get('APP_KEY', ''),
];
