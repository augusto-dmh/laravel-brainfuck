<?php

declare(strict_types=1);

use Laravel\Brainfuck\Support\Env;

return [
    'default' => Env::get('QUEUE_CONNECTION', 'sync'),

    'connections' => [
        'sync' => [
            'driver' => 'sync',
        ],

        'database' => [
            'driver' => 'database',
            'table' => 'jobs',
            'retry_after' => (int) Env::get('QUEUE_RETRY_AFTER', '90'),
        ],
    ],
];
