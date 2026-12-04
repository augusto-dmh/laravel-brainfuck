<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Laravel\Brainfuck\Http\Client\Client;
use Laravel\Brainfuck\Http\Client\RequestException;
use Laravel\Brainfuck\Http\Client\StreamTransport;

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8095', '/');
$client = new Client(new StreamTransport(5));

$health = $client->get($base.'/health')->send();

if (! $health->successful() || ($health->json()['status'] ?? null) !== 'ok') {
    fwrite(STDERR, "FAIL: /health returned {$health->status()} with [{$health->body()}]\n");
    exit(1);
}

$echo = $client->post($base.'/echo')->withBody('tape-memory', 'text/plain')->send();

if (! $echo->successful() || $echo->body() !== 'tape-memory') {
    fwrite(STDERR, "FAIL: /echo returned {$echo->status()} with [{$echo->body()}]\n");
    exit(1);
}

$hello = $client->get($base.'/hello/Augusto%20Henriques')->send();

if (! $hello->successful() || ! str_contains($hello->body(), 'Augusto Henriques')) {
    fwrite(STDERR, "FAIL: /hello did not render the name\n");
    exit(1);
}

$missing = $client->get($base.'/nothing-here')->send();

if (! $missing->clientError()) {
    fwrite(STDERR, "FAIL: 404 route returned {$missing->status()}\n");
    exit(1);
}

try {
    $missing->throw();
    fwrite(STDERR, "FAIL: throw() accepted a 404 response\n");
    exit(1);
} catch (RequestException $exception) {
    if ($exception->getCode() !== 404) {
        fwrite(STDERR, "FAIL: exception code was {$exception->getCode()}\n");
        exit(1);
    }
}

echo "HTTP client smoke test passed against {$base}.\n";
