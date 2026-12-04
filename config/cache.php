<?php

declare(strict_types=1);

use Laravel\Brainfuck\Support\Env;

return [
    'default' => Env::get('CACHE_DRIVER', 'file'),

    'stores' => [
        'array' => [
            'driver' => 'array',
        ],

        'file' => [
            'driver' => 'file',
            'path' => Env::get('CACHE_PATH', dirname(__DIR__).'/storage/framework/cache'),
        ],

        'database' => [
            'driver' => 'database',
            'connection' => null,
            'table' => 'cache',
        ],
    ],

    'prefix' => Env::get('CACHE_PREFIX', ''),
];
