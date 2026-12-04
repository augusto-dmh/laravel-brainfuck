<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Laravel\Brainfuck\Http\Kernel;
use Laravel\Brainfuck\Http\Request;

$router = require dirname(__DIR__).'/app/routes.php';

$debug = ($_SERVER['BRAINFUCK_DEBUG'] ?? getenv('BRAINFUCK_DEBUG')) === '1';

$kernel = new Kernel($router, debug: $debug);
$response = $kernel->handle(Request::fromGlobals());

$response->send();
