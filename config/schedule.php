<?php

declare(strict_types=1);

use Laravel\Brainfuck\Support\Env;

return [
    // Empty means "use the PHP default timezone".
    'timezone' => Env::get('SCHEDULE_TIMEZONE', ''),

    'lock_path' => Env::get('SCHEDULE_LOCK_PATH', dirname(__DIR__).'/storage/framework/locks'),
];
