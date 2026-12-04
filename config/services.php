<?php

declare(strict_types=1);

use Laravel\Brainfuck\Support\Env;

$baseUrl = rtrim(Env::get('APP_URL', 'http://localhost') ?? 'http://localhost', '/');

return [
    'default' => Env::get('SOCIAL_DRIVER', 'github'),

    'github' => [
        'client_id' => Env::get('GITHUB_CLIENT_ID', ''),
        'client_secret' => Env::get('GITHUB_CLIENT_SECRET', ''),
        'redirect' => Env::get('GITHUB_REDIRECT_URI', $baseUrl.'/auth/github/callback'),
    ],

    'google' => [
        'client_id' => Env::get('GOOGLE_CLIENT_ID', ''),
        'client_secret' => Env::get('GOOGLE_CLIENT_SECRET', ''),
        'redirect' => Env::get('GOOGLE_REDIRECT_URI', $baseUrl.'/auth/google/callback'),
    ],
];
