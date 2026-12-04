<?php

declare(strict_types=1);

return [
    'name' => 'Laravel Brainfuck',
    'tagline' => 'The full-stack Brainfuck framework.',
    'version' => '1.0.0',
    'github' => 'https://github.com/augusto-dmh/laravel-brainfuck',
    'groups' => [
        'Getting started' => ['installation', 'routing', 'views'],
        'The framework' => ['database', 'auth'],
        'Beyond the request' => ['queues', 'workflows', 'broadcasting'],
        'Quality' => ['testing'],
    ],
    'pages' => [
        'installation' => [
            'title' => 'Installation',
            'description' => 'Requirements, first boot, environment variables and running Laravel Brainfuck in production.',
        ],
        'routing' => [
            'title' => 'Routing',
            'description' => 'Handlers, parameters, groups, middleware, responses and the HTTP kernel.',
        ],
        'views' => [
            'title' => 'Views',
            'description' => 'Brainfuck Blade: templates compile to Brainfuck, with escaping, raw values and caching.',
        ],
        'database' => [
            'title' => 'Database',
            'description' => 'Connections, the query builder, models, relations, migrations, seeders and factories.',
        ],
        'auth' => [
            'title' => 'Authentication',
            'description' => 'Sessions, CSRF, validation, guards, gates, policies, password reset and verification.',
        ],
        'queues' => [
            'title' => 'Queues & scheduling',
            'description' => 'Jobs, workers, retries, failed jobs, queued notifications and the cron scheduler.',
        ],
        'workflows' => [
            'title' => 'Workflows',
            'description' => 'Durable multi-step runs with checkpoints, sleeps, Brainfuck steps and crash recovery.',
        ],
        'broadcasting' => [
            'title' => 'Broadcasting',
            'description' => 'Events, channels, Server-Sent Events, pages, fragments and pagination.',
        ],
        'testing' => [
            'title' => 'Testing',
            'description' => 'The test client, database assertions, factories, generators and the smoke scripts.',
        ],
    ],
];
