<?php

declare(strict_types=1);

use Laravel\Brainfuck\Bf;
use Laravel\Brainfuck\Builder;
use Laravel\Brainfuck\Console\Application;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Machine;
use Laravel\Brainfuck\Program;
use Laravel\Brainfuck\Template;

$machine = new Machine();
$template = new Template($machine);
$landing = file_get_contents(__DIR__.'/views/landing.html');

if ($landing === false) {
    throw new RuntimeException('Unable to load the landing page.');
}

$router = new Router();

$router->get('/', function () use ($template, $landing): Response {
    return Response::html($template->render($landing, [
        'year' => date('Y'),
        'version' => Application::VERSION,
        'php_version' => PHP_VERSION,
    ]));
});

$router->get('/hello/{name}', function (string $name) use ($template): Response {
    return Response::html($template->render(<<<'HTML'
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hello, {{ name }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #0b0b0f; color: #f5f5f7; font: 18px/1.6 ui-monospace, SFMono-Regular, Menlo, monospace; }
        main { max-width: 720px; padding: 48px; border: 1px solid #2a2a33; border-radius: 16px; background: #121218; }
        h1 { color: #ff2d20; font-size: clamp(2rem, 7vw, 4rem); line-height: 1.05; margin: 0 0 16px; }
        p { color: #9b9ba3; margin: 0 0 24px; }
        a { color: #ff2d20; }
    </style>
</head>
<body>
<main>
    <p>Rendered by a Brainfuck program.</p>
    <h1>Hello, {{ name }}!</h1>
    <p>Your name survived {{ name_length }} bytes of input, one NUL terminator and 30,000 cells of pure determination.</p>
    <p><a href="/">Back to the framework that should not exist</a></p>
</main>
</body>
</html>
HTML, [
        'name' => $name,
        'name_length' => strlen($name),
    ]));
});

$router->post('/echo', Builder::make()->cat()->program('echo'));

$router->get('/programs/hello', function (): Response {
    $program = Program::fromFile(dirname(__DIR__).'/programs/hello.bf');

    return Response::text(Bf::run($program));
});

$router->get('/health', function (): Response {
    return Response::json([
        'status' => 'ok',
        'engine' => 'brainfuck',
        'instructions' => 8,
        'cells' => 30000,
        'regret' => 'unbounded',
    ]);
});

$router->group('/api', function (Router $router): void {
    $router->get('/hello/{name}', function (string $name): Response {
        return Response::json([
            'message' => "Hello, {$name}!",
            'transport' => 'Brainfuck',
            'sanity' => null,
        ]);
    });
});

$router->get('/guarded', function (): Response {
    return Response::json(['message' => 'The middleware liked your header.']);
})->middleware([static function (Request $request, Closure $next): Response {
    if ($request->header('X-Brainfuck') !== 'yes') {
        return Response::json([
            'message' => 'Send X-Brainfuck: yes. The framework cannot read your mind; it can barely read bytes.',
        ], 401);
    }

    return $next($request);
}]);

$router->fallback(function () use ($template): Response {
    return Response::html($template->render(<<<'HTML'
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>404 — lost in the tape</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #0b0b0f; color: #f5f5f7; font: 18px/1.6 ui-monospace, SFMono-Regular, Menlo, monospace; }
        main { max-width: 680px; padding: 48px; border: 1px solid #2a2a33; border-radius: 16px; background: #121218; }
        h1 { color: #ff2d20; font-size: clamp(2rem, 7vw, 4rem); line-height: 1.05; margin: 0 0 16px; }
        p { color: #9b9ba3; }
        a { color: #ff2d20; }
    </style>
</head>
<body>
<main>
    <p>404</p>
    <h1>The pointer left the tape.</h1>
    <p>Nothing lives at {{ path }}. Try the front page, where the batteries are.</p>
    <p><a href="/">Go home</a></p>
</main>
</body>
</html>
HTML, ['path' => $_SERVER['REQUEST_URI'] ?? '/']), 404);
});

return $router;
