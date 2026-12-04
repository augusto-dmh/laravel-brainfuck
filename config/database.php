<?php

declare(strict_types=1);

use Laravel\Brainfuck\Support\Env;

$database = Env::get('DB_DATABASE');

if ($database === null || $database === '') {
    $database = dirname(__DIR__).'/database/database.sqlite';
}

return [
    'default' => Env::get('DB_CONNECTION', 'sqlite'),
    'connections' => [
        'sqlite' => [
            'driver' => 'sqlite',
            'database' => $database,
        ],
        'mysql' => [
            'driver' => 'mysql',
            'host' => Env::get('DB_HOST', '127.0.0.1'),
            'port' => Env::int('DB_PORT', 3306),
            'database' => Env::get('DB_DATABASE', 'brainfuck'),
            'username' => Env::get('DB_USERNAME', 'root'),
            'password' => Env::get('DB_PASSWORD', ''),
            'charset' => 'utf8mb4',
        ],
        'pgsql' => [
            'driver' => 'pgsql',
            'host' => Env::get('DB_HOST', '127.0.0.1'),
            'port' => Env::int('DB_PORT', 5432),
            'database' => Env::get('DB_DATABASE', 'brainfuck'),
            'username' => Env::get('DB_USERNAME', 'postgres'),
            'password' => Env::get('DB_PASSWORD', ''),
            'charset' => 'utf8',
        ],
    ],
];
