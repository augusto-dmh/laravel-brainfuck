<?php

declare(strict_types=1);

use Laravel\Brainfuck\Support\Env;

return [
    'driver' => Env::get('SESSION_DRIVER', 'file'),
    'lifetime' => Env::int('SESSION_LIFETIME', 120),
    'path' => Env::get('SESSION_PATH', dirname(__DIR__).'/storage/framework/sessions'),
    'cookie' => Env::get('SESSION_COOKIE', 'brainfuck_session'),
    'domain' => Env::get('SESSION_DOMAIN', ''),
    'secure' => Env::bool('SESSION_SECURE_COOKIE', false),
    'http_only' => true,
    'same_site' => Env::get('SESSION_SAME_SITE', 'Lax'),
];
