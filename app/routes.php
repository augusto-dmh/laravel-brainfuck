<?php

declare(strict_types=1);

use Laravel\Brainfuck\Bf;
use Laravel\Brainfuck\Builder;
use Laravel\Brainfuck\Console\Application;
use Laravel\Brainfuck\Http\Middleware\Authenticate;
use Laravel\Brainfuck\Http\Middleware\RedirectIfAuthenticated;
use Laravel\Brainfuck\Http\Middleware\StartSession;
use Laravel\Brainfuck\Http\Middleware\VerifyCsrfToken;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Foundation\Application as FoundationApplication;
use Laravel\Brainfuck\Machine;
use Laravel\Brainfuck\Program;
use Laravel\Brainfuck\Template;
use Laravel\Brainfuck\Support\Facades\Auth;
use Laravel\Brainfuck\Support\Facades\Hash;
use App\Models\Post;
use App\Models\User;

$machine = new Machine();
$template = new Template($machine);
$landing = file_get_contents(__DIR__.'/views/landing.html');

if ($landing === false) {
    throw new RuntimeException('Unable to load the landing page.');
}

$router = new Router();

if (FoundationApplication::instance() !== null) {
    $router->middleware([
        StartSession::class,
        VerifyCsrfToken::class,
    ]);
}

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

$authLayout = static function (string $heading, string $content) use ($template): Response {
    return Response::html($template->render(<<<'HTML'
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ heading }} — Laravel Brainfuck</title>
    <style>
        :root { --bg: #0b0b0f; --panel: #121218; --line: #2a2a33; --text: #f5f5f7; --muted: #9b9ba3; --red: #ff2d20; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: var(--bg); color: var(--text); font: 17px/1.7 ui-monospace, SFMono-Regular, Menlo, monospace; }
        main { width: min(560px, calc(100vw - 32px)); padding: 40px; border: 1px solid var(--line); border-radius: 16px; background: var(--panel); }
        h1 { font-size: clamp(1.8rem, 5vw, 2.6rem); line-height: 1.05; margin: 8px 0 12px; }
        a { color: var(--red); }
        .eyebrow { color: var(--red); text-transform: uppercase; letter-spacing: .18em; font-size: 11px; margin: 0; }
        .lede { color: var(--muted); margin: 0 0 24px; font-size: 15px; }
        form { display: grid; gap: 14px; }
        label { display: grid; gap: 6px; color: var(--muted); font-size: 13px; }
        input[type=email], input[type=password], input[type=text] { width: 100%; padding: 11px 12px; border: 1px solid var(--line); border-radius: 9px; background: #0b0b0f; color: var(--text); font: inherit; }
        input:focus { outline: 2px solid var(--red); outline-offset: 1px; }
        .check { display: flex; align-items: center; gap: 8px; }
        button { justify-self: start; padding: 11px 20px; border: 0; border-radius: 9px; background: var(--red); color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        button.danger { background: #3a1210; color: #ff8d84; border: 1px solid #64211d; }
        .errors { border: 1px solid #64211d; background: #1f0d0c; color: #ff8d84; border-radius: 9px; padding: 10px 14px; margin: 0 0 18px; font-size: 14px; }
        .errors p { margin: 0; }
        .alt { color: var(--muted); font-size: 14px; margin: 22px 0 0; }
        .card { border: 1px solid var(--line); border-radius: 12px; padding: 16px 18px; margin: 0 0 20px; }
        .card p { display: flex; justify-content: space-between; gap: 16px; margin: 0; padding: 6px 0; border-bottom: 1px solid #1d1d24; }
        .card p:last-child { border-bottom: 0; }
        .card span { color: var(--muted); }
    </style>
</head>
<body>
<main>
    <p class="eyebrow">Laravel Brainfuck</p>
    <h1>{{ heading }}</h1>
    {!! content !!}
</main>
</body>
</html>
HTML, [
        'heading' => $heading,
        'content' => $content,
    ]));
};

$errorsBlock = static function (Request $request): string {
    $session = $request->sessionOrNull();

    if ($session === null) {
        return '';
    }

    $messages = [];

    foreach ($session->errors() as $list) {
        foreach ($list as $message) {
            $messages[] = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
    }

    if ($messages === []) {
        return '';
    }

    return '<div class="errors">'.implode('', array_map(
        static fn (string $message): string => '<p>'.$message.'</p>',
        $messages,
    )).'</div>';
};

$oldString = static function (Request $request, string $key): string {
    $value = $request->old($key);

    return is_string($value) ? $value : '';
};

$router->get('/login', function (Request $request) use ($template, $authLayout, $errorsBlock, $oldString): Response {
    $content = $template->render(<<<'HTML'
<p class="lede">Sign in to prove you are a person with a tape. Demo account: <strong>demo@example.com</strong> / <strong>password</strong>.</p>
{!! errors !!}
<form method="post" action="/login">
    <input type="hidden" name="_token" value="{{ csrf }}">
    <label>Email
        <input type="email" name="email" value="{{ email }}" required autofocus>
    </label>
    <label>Password
        <input type="password" name="password" required>
    </label>
    <label class="check"><input type="checkbox" name="remember" value="1"> Remember this tape</label>
    <button type="submit">Sign in</button>
</form>
<p class="alt">No account? <a href="/register">Register</a> · <a href="/">Home</a></p>
HTML, [
        'csrf' => $request->session()->token(),
        'email' => $oldString($request, 'email'),
        'errors' => $errorsBlock($request),
    ]);

    return $authLayout('Sign in', $content);
})->middleware([RedirectIfAuthenticated::class]);

$router->post('/login', function (Request $request): Response {
    $credentials = $request->validate([
        'email' => 'required|email',
        'password' => 'required|string',
    ]);

    $remember = $request->input('remember') === '1';

    if (! Auth::attempt($credentials, $remember)) {
        $request->session()->flashErrors([
            'email' => ['These credentials do not match our records.'],
        ]);
        $request->session()->flashInput(['email' => $credentials['email']]);

        return Response::redirect('/login');
    }

    $intended = $request->session()->pull('url.intended', '/dashboard');

    return Response::redirect(is_string($intended) && str_starts_with($intended, '/') && ! str_starts_with($intended, '//') ? $intended : '/dashboard');
})->middleware([RedirectIfAuthenticated::class]);

$router->get('/register', function (Request $request) use ($template, $authLayout, $errorsBlock, $oldString): Response {
    $content = $template->render(<<<'HTML'
<p class="lede">Create an account. The password is hashed, the tape is not judged.</p>
{!! errors !!}
<form method="post" action="/register">
    <input type="hidden" name="_token" value="{{ csrf }}">
    <label>Name
        <input type="text" name="name" value="{{ name }}" required autofocus>
    </label>
    <label>Email
        <input type="email" name="email" value="{{ email }}" required>
    </label>
    <label>Password
        <input type="password" name="password" required>
    </label>
    <label>Confirm password
        <input type="password" name="password_confirmation" required>
    </label>
    <button type="submit">Create account</button>
</form>
<p class="alt">Already registered? <a href="/login">Sign in</a> · <a href="/">Home</a></p>
HTML, [
        'csrf' => $request->session()->token(),
        'name' => $oldString($request, 'name'),
        'email' => $oldString($request, 'email'),
        'errors' => $errorsBlock($request),
    ]);

    return $authLayout('Create an account', $content);
})->middleware([RedirectIfAuthenticated::class]);

$router->post('/register', function (Request $request): Response {
    $validated = $request->validate([
        'name' => 'required|string|min:2|max:80',
        'email' => 'required|email|unique:users,email',
        'password' => 'required|string|min:8|confirmed',
    ]);

    $user = User::create([
        'name' => (string) $validated['name'],
        'email' => (string) $validated['email'],
        'password' => Hash::make((string) $validated['password']),
    ]);

    Auth::login($user);

    return Response::redirect('/dashboard');
})->middleware([RedirectIfAuthenticated::class]);

$router->post('/logout', function (): Response {
    Auth::logout();

    return Response::redirect('/');
})->middleware([Authenticate::class]);

$router->get('/dashboard', function (Request $request) use ($template, $authLayout): Response {
    $user = Auth::user();

    if (! $user instanceof User) {
        return Response::redirect('/login');
    }

    $content = $template->render(<<<'HTML'
<p class="lede">The session is signed, the cookie is rotated, the tape is yours.</p>
<div class="card">
    <p><span>Name</span><strong>{{ name }}</strong></p>
    <p><span>Email</span><strong>{{ email }}</strong></p>
    <p><span>User id</span><strong>{{ id }}</strong></p>
</div>
<form method="post" action="/logout">
    <input type="hidden" name="_token" value="{{ csrf }}">
    <button type="submit" class="danger">Sign out</button>
</form>
<p class="alt"><a href="/blog">Read the blog</a> · <a href="/">Home</a></p>
HTML, [
        'name' => (string) $user->name,
        'email' => (string) $user->email,
        'id' => $user->getAuthIdentifier(),
        'csrf' => $request->session()->token(),
    ]);

    return $authLayout('Dashboard', $content);
})->middleware([Authenticate::class]);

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
