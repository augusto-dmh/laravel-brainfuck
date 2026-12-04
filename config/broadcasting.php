<?php

declare(strict_types=1);

use Laravel\Brainfuck\Support\Env;

return [
    'driver' => Env::get('BROADCAST_DRIVER', 'file'),

    // Append-only channel logs; one file per channel.
    'path' => Env::get('BROADCAST_PATH', dirname(__DIR__).'/storage/framework/broadcast'),

    // Seconds an SSE connection waits for a message before it closes and the
    // client reconnects. Keep it low behind a single-threaded dev server.
    'sse_timeout' => (int) Env::get('BROADCAST_SSE_TIMEOUT', '15'),

    'poll_ms' => (int) Env::get('BROADCAST_POLL_MS', '100'),
];
