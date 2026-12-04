<?php

declare(strict_types=1);

use Laravel\Brainfuck\Support\Env;

return [
    'default' => Env::get('FILESYSTEM_DISK', 'local'),

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => Env::get('FILESYSTEM_ROOT', dirname(__DIR__).'/storage/app'),
            'url' => null,
        ],

        'public' => [
            'driver' => 'local',
            'root' => dirname(__DIR__).'/public/storage',
            'url' => rtrim((string) Env::get('APP_URL', 'http://localhost'), '/').'/storage',
        ],
    ],
];
