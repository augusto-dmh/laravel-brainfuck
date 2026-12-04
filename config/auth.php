<?php

declare(strict_types=1);

use App\Models\User;
use Laravel\Brainfuck\Support\Env;

return [
    'defaults' => [
        'guard' => Env::get('AUTH_GUARD', 'web'),
        'passwords' => 'users',
        'provider' => 'users',
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => User::class,
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'remember' => 576000,

    'verification' => [
        'provider' => 'users',
        'table' => 'email_verification_tokens',
        'expire' => 1440,
    ],
];
