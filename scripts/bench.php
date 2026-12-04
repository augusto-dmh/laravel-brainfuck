<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Laravel\Brainfuck\Http\Kernel;
use Laravel\Brainfuck\Http\Request;

$router = require dirname(__DIR__).'/app/routes.php';
$kernel = new Kernel($router);
$request = Request::create('GET', '/');

$kernel->handle($request);

$runs = 20;
$start = hrtime(true);

for ($i = 0; $i < $runs; $i++) {
    $response = $kernel->handle($request);
}

$elapsed = (hrtime(true) - $start) / 1e9;
$average = $elapsed / $runs;

printf(
    "Landing page: %d bytes, %d runs, %.1f ms average, %.1f req/s in-process.\n",
    strlen($response->body()),
    $runs,
    $average * 1000,
    $average > 0 ? 1 / $average : 0,
);

if ($response->status() !== 200 || ! str_contains($response->body(), 'This page is Brainfuck')) {
    fwrite(STDERR, "Benchmark response was not the expected landing page.\n");
    exit(1);
}
