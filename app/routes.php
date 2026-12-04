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
use App\Models\Post;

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

$router->get('/blog', function () use ($template): Response {
    $posts = Post::query()->orderBy('published_at', 'desc')->orderBy('id', 'desc')->get();
    $items = '';

    foreach ($posts as $post) {
        $body = (string) $post->body;
        $excerpt = strlen($body) > 180 ? substr($body, 0, 180).'…' : $body;

        $items .= $template->render(<<<'HTML'
<article class="post">
    <h2><a href="{{ url }}">{{ title }}</a></h2>
    <p class="meta">{{ date }} · {{ comments }} comment(s)</p>
    <p>{{ excerpt }}</p>
</article>
HTML, [
            'url' => '/blog/'.$post->getKey(),
            'title' => (string) $post->title,
            'date' => $post->published_at?->format('F j, Y') ?? 'Unpublished',
            'comments' => count($post->comments),
            'excerpt' => $excerpt,
        ]);
    }

    if ($items === '') {
        $items = '<p>No posts yet. Run <code>php artisan migrate --seed</code> and the tape will provide.</p>';
    }

    return Response::html($template->render(<<<'HTML'
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>The Blog — Laravel Brainfuck</title>
    <style>
        :root { --bg: #0b0b0f; --panel: #121218; --line: #2a2a33; --text: #f5f5f7; --muted: #9b9ba3; --red: #ff2d20; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: var(--bg); color: var(--text); font: 17px/1.7 ui-monospace, SFMono-Regular, Menlo, monospace; }
        main { max-width: 780px; margin: 0 auto; padding: 64px 24px 96px; }
        a { color: var(--red); }
        h1 { font-size: clamp(2rem, 6vw, 3.4rem); line-height: 1.05; margin: 8px 0 16px; }
        .eyebrow { color: var(--red); text-transform: uppercase; letter-spacing: .18em; font-size: 12px; }
        .lede { color: var(--muted); margin: 0 0 40px; }
        .post { border: 1px solid var(--line); border-radius: 14px; background: var(--panel); padding: 24px 26px; margin: 0 0 18px; }
        .post h2 { margin: 0 0 6px; font-size: 1.25rem; }
        .post h2 a { text-decoration: none; }
        .meta { color: var(--muted); font-size: 13px; margin: 0 0 12px; }
        .post p:last-child { color: var(--muted); margin: 0; }
        .back { display: inline-block; margin-top: 28px; color: var(--muted); }
    </style>
</head>
<body>
<main>
    <p class="eyebrow">The demo blog</p>
    <h1>Posts from the tape</h1>
    <p class="lede">Every title, date and excerpt below was read from SQLite and rendered by a Brainfuck template.</p>
    {!! posts !!}
    <a class="back" href="/">Back to the framework that should not exist</a>
</main>
</body>
</html>
HTML, ['posts' => $items]));
});

$router->get('/blog/{id}', function (int $id) use ($template): Response {
    $post = Post::find($id);

    if ($post === null) {
        return Response::html($template->render(<<<'HTML'
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>No such post</title>
    <style>body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #0b0b0f; color: #f5f5f7; font: 17px/1.7 ui-monospace, Menlo, monospace; } main { max-width: 620px; padding: 48px; border: 1px solid #2a2a33; border-radius: 16px; background: #121218; } h1 { color: #ff2d20; } a { color: #ff2d20; }</style>
</head>
<body>
<main>
    <p>404</p>
    <h1>That post is not on the tape.</h1>
    <p>Nothing was written at id {{ id }}. The pointer looked. The pointer left.</p>
    <p><a href="/blog">Back to the blog</a></p>
</main>
</body>
</html>
HTML, ['id' => $id]), 404);
    }

    $comments = '';

    foreach ($post->comments as $comment) {
        $comments .= $template->render(<<<'HTML'
<div class="comment">
    <strong>{{ author }}</strong>
    <p>{{ body }}</p>
</div>
HTML, [
            'author' => (string) $comment->author,
            'body' => (string) $comment->body,
        ]);
    }

    if ($comments === '') {
        $comments = '<p class="empty">No comments yet. The tape is a quiet place.</p>';
    }

    return Response::html($template->render(<<<'HTML'
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ title }} — Laravel Brainfuck</title>
    <style>
        :root { --bg: #0b0b0f; --panel: #121218; --line: #2a2a33; --text: #f5f5f7; --muted: #9b9ba3; --red: #ff2d20; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: var(--bg); color: var(--text); font: 17px/1.7 ui-monospace, SFMono-Regular, Menlo, monospace; }
        main { max-width: 780px; margin: 0 auto; padding: 64px 24px 96px; }
        a { color: var(--red); }
        h1 { font-size: clamp(2rem, 6vw, 3.2rem); line-height: 1.08; margin: 8px 0 10px; }
        .meta { color: var(--muted); font-size: 13px; margin: 0 0 32px; }
        .body { border: 1px solid var(--line); border-radius: 14px; background: var(--panel); padding: 24px 26px; white-space: pre-line; }
        h2 { margin: 40px 0 14px; font-size: 1.1rem; color: var(--muted); text-transform: uppercase; letter-spacing: .14em; }
        .comment { border-left: 3px solid var(--red); padding: 4px 0 4px 18px; margin: 0 0 18px; }
        .comment p { margin: 4px 0 0; color: var(--muted); }
        .empty { color: var(--muted); }
        .back { display: inline-block; margin-top: 28px; color: var(--muted); }
    </style>
</head>
<body>
<main>
    <h1>{{ title }}</h1>
    <p class="meta">{{ date }}</p>
    <div class="body">{{ body }}</div>
    <h2>Comments</h2>
    {!! comments !!}
    <a class="back" href="/blog">Back to the blog</a>
</main>
</body>
</html>
HTML, [
        'title' => (string) $post->title,
        'date' => $post->published_at?->format('F j, Y') ?? 'Unpublished',
        'body' => (string) $post->body,
        'comments' => $comments,
    ]));
});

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
