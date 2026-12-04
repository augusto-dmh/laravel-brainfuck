<?php

declare(strict_types=1);

use Laravel\Brainfuck\Support\Env;

return [
    'default' => Env::get('MAIL_MAILER', 'log'),

    'from' => [
        'address' => Env::get('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => Env::get('MAIL_FROM_NAME', 'Laravel Brainfuck'),
    ],

    'digest' => [
        'address' => Env::get('MAIL_DIGEST_ADDRESS', 'demo@example.com'),
        'days' => (int) Env::get('MAIL_DIGEST_DAYS', '7'),
        'limit' => (int) Env::get('MAIL_DIGEST_LIMIT', '5'),
    ],

    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'host' => Env::get('MAIL_HOST', '127.0.0.1'),
            'port' => (int) Env::get('MAIL_PORT', '2525'),
            'username' => Env::get('MAIL_USERNAME'),
            'password' => Env::get('MAIL_PASSWORD'),
            'encryption' => Env::get('MAIL_ENCRYPTION'),
            'timeout' => (int) Env::get('MAIL_TIMEOUT', '10'),
            'hostname' => Env::get('MAIL_HOSTNAME', 'localhost'),
        ],

        'log' => [
            'transport' => 'log',
            'path' => Env::get('MAIL_LOG_PATH', dirname(__DIR__).'/storage/logs/mail.log'),
        ],

        'array' => [
            'transport' => 'array',
        ],
    ],
];
