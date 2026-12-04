<?php

declare(strict_types=1);

use Laravel\Brainfuck\Bf;
use Laravel\Brainfuck\Builder;
use Laravel\Brainfuck\Auth\Passwords\PasswordBroker;
use Laravel\Brainfuck\Auth\Social\SocialAuthenticationException;
use Laravel\Brainfuck\Console\Application;
use Laravel\Brainfuck\Http\Middleware\Authenticate;
use Laravel\Brainfuck\Http\Middleware\RedirectIfAuthenticated;
use Laravel\Brainfuck\Http\Middleware\StartSession;
use Laravel\Brainfuck\Http\Middleware\VerifyCsrfToken;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Http\UploadedFile;
use Laravel\Brainfuck\Foundation\Application as FoundationApplication;
use Laravel\Brainfuck\Machine;
use Laravel\Brainfuck\Program;
use Laravel\Brainfuck\Template;
use Laravel\Brainfuck\Support\Facades\Auth;
use Laravel\Brainfuck\Support\Facades\EmailVerification;
use Laravel\Brainfuck\Support\Facades\Hash;
use Laravel\Brainfuck\Support\Facades\Password;
use Laravel\Brainfuck\Support\Facades\Social;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Events\NotePublished;
use App\Notifications\CommentPosted;
use Laravel\Brainfuck\Support\Facades\Gate;
use Laravel\Brainfuck\Support\Facades\Storage;
use Laravel\Brainfuck\Broadcasting\BroadcastManager;
use Laravel\Brainfuck\Page\Page;
use Laravel\Brainfuck\Support\Facades\Broadcast;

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

$router->get('/blog/{id}', function (int $id, Request $request) use ($template): Response {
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

    $viewer = Auth::user();
    $viewer = $viewer instanceof User ? $viewer : null;
    $isAuthor = $viewer !== null
        && is_numeric($post->getAttribute('user_id'))
        && (int) $post->getAttribute('user_id') === (int) $viewer->getKey();

    $comments = '';

    foreach ($post->comments as $comment) {
        $delete = '';

        if ($viewer !== null && Gate::allows('delete', $comment)) {
            $delete = $template->render(<<<'HTML'
<form method="post" action="/comments/{{ comment_id }}" class="delete">
    <input type="hidden" name="_token" value="{{ csrf }}">
    <button type="submit">Delete</button>
</form>
HTML, [
                'comment_id' => (string) $comment->getKey(),
                'csrf' => $request->session()->token(),
            ]);
        }

        $comments .= $template->render(<<<'HTML'
<div class="comment">
    <div class="comment-head"><strong>{{ author }}</strong>{!! delete !!}</div>
    <p>{{ body }}</p>
</div>
HTML, [
            'author' => (string) $comment->author,
            'body' => (string) $comment->body,
            'delete' => $delete,
        ]);
    }

    if ($comments === '') {
        $comments = '<p class="empty">No comments yet. The tape is a quiet place.</p>';
    }

    $oldBody = $request->old('body');
    $commentForm = $viewer === null
        ? '<p class="empty"><a href="/login">Sign in</a> to leave a comment.</p>'
        : $template->render(<<<'HTML'
<form method="post" action="/blog/{{ post_id }}/comments" class="stack">
    <input type="hidden" name="_token" value="{{ csrf }}">
    <label>Your comment
        <textarea name="body" rows="4" required minlength="2" maxlength="1000">{{ body }}</textarea>
    </label>
    <button type="submit">Post comment</button>
</form>
HTML, [
            'post_id' => (string) $post->getKey(),
            'csrf' => $request->session()->token(),
            'body' => is_string($oldBody) ? $oldBody : '',
        ]);

    $image = $post->imageUrl();
    $cover = $image === null
        ? ''
        : '<img class="cover" src="'.htmlspecialchars($image, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" alt="Cover image for '.htmlspecialchars((string) $post->title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">';

    $uploadForm = $isAuthor
        ? $template->render(<<<'HTML'
<form method="post" action="/blog/{{ post_id }}/image" enctype="multipart/form-data" class="stack upload">
    <input type="hidden" name="_token" value="{{ csrf }}">
    <label>Cover image (JPEG, PNG, GIF or WebP, up to 2 MB)
        <input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp" required>
    </label>
    <button type="submit">Upload image</button>
</form>
HTML, [
            'post_id' => (string) $post->getKey(),
            'csrf' => $request->session()->token(),
        ])
        : '';

    $session = $request->sessionOrNull();
    $status = $session?->get('status');
    $notice = is_string($status) && $status !== ''
        ? '<div class="notice">'.htmlspecialchars($status, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>'
        : '';

    $errorMessages = [];

    foreach ($session?->errors() ?? [] as $list) {
        foreach ($list as $message) {
            $errorMessages[] = '<p>'.htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</p>';
        }
    }

    $errors = $errorMessages === [] ? '' : '<div class="errors">'.implode('', $errorMessages).'</div>';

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
        .cover { display: block; width: 100%; border-radius: 14px; border: 1px solid var(--line); margin: 0 0 24px; }
        .notice { border: 1px solid #1f5135; background: #0c1f15; color: #7ee2a8; border-radius: 9px; padding: 10px 14px; margin: 0 0 20px; font-size: 14px; }
        .errors { border: 1px solid #64211d; background: #1f0d0c; color: #ff8d84; border-radius: 9px; padding: 10px 14px; margin: 0 0 20px; font-size: 14px; }
        .errors p { margin: 0; }
        .body { border: 1px solid var(--line); border-radius: 14px; background: var(--panel); padding: 24px 26px; white-space: pre-line; }
        h2 { margin: 40px 0 14px; font-size: 1.1rem; color: var(--muted); text-transform: uppercase; letter-spacing: .14em; }
        .comment { border-left: 3px solid var(--red); padding: 4px 0 4px 18px; margin: 0 0 18px; }
        .comment-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .comment p { margin: 4px 0 0; color: var(--muted); }
        .empty { color: var(--muted); }
        .stack { display: grid; gap: 12px; margin: 24px 0 0; }
        label { display: grid; gap: 6px; color: var(--muted); font-size: 13px; }
        textarea { width: 100%; padding: 11px 12px; border: 1px solid var(--line); border-radius: 9px; background: #0b0b0f; color: var(--text); font: inherit; }
        input[type=file] { color: var(--muted); font: inherit; }
        .stack button { justify-self: start; padding: 10px 18px; border: 0; border-radius: 8px; background: var(--red); color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .delete button { padding: 4px 10px; border: 1px solid #64211d; border-radius: 7px; background: #3a1210; color: #ff8d84; font: inherit; font-size: 12px; cursor: pointer; }
        .upload { border-top: 1px solid var(--line); padding-top: 24px; }
        .back { display: inline-block; margin-top: 28px; color: var(--muted); }
    </style>
</head>
<body>
<main>
    <h1>{{ title }}</h1>
    <p class="meta">{{ date }}</p>
    {!! errors !!}
    {!! notice !!}
    {!! cover !!}
    <div class="body">{{ body }}</div>
    <h2>Comments</h2>
    {!! comments !!}
    {!! comment_form !!}
    {!! upload_form !!}
    <a class="back" href="/blog">Back to the blog</a>
</main>
</body>
</html>
HTML, [
        'title' => (string) $post->title,
        'date' => $post->published_at?->format('F j, Y') ?? 'Unpublished',
        'body' => (string) $post->body,
        'comments' => $comments,
        'comment_form' => $commentForm,
        'upload_form' => $uploadForm,
        'cover' => $cover,
        'notice' => $notice,
        'errors' => $errors,
    ]));
});

$router->post('/blog/{id}/comments', function (int $id, Request $request): Response {
    $post = Post::find($id);

    if ($post === null) {
        return Response::text('That post is not on the tape.', 404);
    }

    $user = Auth::user();

    if (! $user instanceof User) {
        return Response::redirect('/login');
    }

    $validated = $request->validate([
        'body' => 'required|string|min:2|max:1000',
    ]);

    $comment = Comment::create([
        'post_id' => (int) $post->getKey(),
        'user_id' => (int) $user->getKey(),
        'author' => (string) $user->name,
        'body' => trim((string) $validated['body']),
    ]);

    $author = $post->author;

    if ($author instanceof User) {
        $author->notify(new CommentPosted(
            (int) $post->getKey(),
            (string) $post->title,
            (string) $user->name,
            (string) $comment->body,
        ));
    }

    $request->session()->flash('status', 'Comment posted. The tape recorded it.');

    return Response::redirect('/blog/'.$post->getKey());
})->middleware([Authenticate::class]);

$router->delete('/comments/{id}', function (int $id, Request $request): Response {
    $comment = Comment::find($id);

    if ($comment === null) {
        return Response::text('That comment is not on the tape.', 404);
    }

    Gate::authorize('delete', $comment);

    $postId = (int) $comment->getAttribute('post_id');
    $comment->delete();

    $request->session()->flash('status', 'Comment deleted. The tape forgets on purpose.');

    return Response::redirect('/blog/'.$postId);
})->middleware([Authenticate::class]);

$router->post('/blog/{id}/image', function (int $id, Request $request): Response {
    $post = Post::find($id);

    if ($post === null) {
        return Response::text('That post is not on the tape.', 404);
    }

    $user = Auth::user();

    if (! $user instanceof User) {
        return Response::redirect('/login');
    }

    $owner = $post->getAttribute('user_id');

    if (is_numeric($owner) && (int) $owner !== (int) $user->getKey()) {
        return Response::text('Only the author may change this post.', 403);
    }

    $validated = $request->validate([
        'image' => 'required|file|image|mimes:jpg,jpeg,png,gif,webp|max:2048',
    ]);

    $file = $validated['image'] ?? null;

    if (! $file instanceof UploadedFile) {
        return Response::text('The upload is not a readable image.', 422);
    }

    $contents = file_get_contents($file->getPathname());

    if ($contents === false) {
        throw new RuntimeException('Unable to read the uploaded image.');
    }

    $extension = $file->extension() !== '' ? $file->extension() : 'bin';
    $path = 'posts/'.$post->getKey().'/'.bin2hex(random_bytes(8)).'.'.$extension;
    $disk = Storage::disk('public');
    $disk->put($path, $contents);

    $previous = $post->getAttribute('image_path');

    if (is_string($previous) && $previous !== '' && $previous !== $path) {
        $disk->delete($previous);
    }

    $post->update(['image_path' => $path]);

    $request->session()->flash('status', 'Image uploaded. The post looks better already.');

    return Response::redirect('/blog/'.$post->getKey());
})->middleware([Authenticate::class]);

$authLayout = static function (string $heading, string $content, int $status = 200) use ($template): Response {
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
        .notice { border: 1px solid #1f5135; background: #0c1f15; color: #7ee2a8; border-radius: 9px; padding: 10px 14px; margin: 0 0 18px; font-size: 14px; }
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
    ]), $status);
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

$statusBlock = static function (Request $request): string {
    $session = $request->sessionOrNull();

    if ($session === null) {
        return '';
    }

    $status = $session->get('status');

    if (! is_string($status) || $status === '') {
        return '';
    }

    return '<div class="notice">'.htmlspecialchars($status, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
};

$router->get('/login', function (Request $request) use ($template, $authLayout, $errorsBlock, $oldString, $statusBlock): Response {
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
{!! status !!}
<p class="alt">No account? <a href="/register">Register</a> · <a href="/forgot-password">Forgot password</a> · <a href="/">Home</a></p>
<p class="alt">Or sign in with <a href="/auth/github/redirect">GitHub</a> · <a href="/auth/google/redirect">Google</a></p>
HTML, [
        'csrf' => $request->session()->token(),
        'email' => $oldString($request, 'email'),
        'errors' => $errorsBlock($request),
        'status' => $statusBlock($request),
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

    EmailVerification::send($user);

    Auth::login($user);

    return Response::redirect('/dashboard');
})->middleware([RedirectIfAuthenticated::class]);

$router->get('/forgot-password', function (Request $request) use ($template, $authLayout, $errorsBlock, $oldString, $statusBlock): Response {
    $content = $template->render(<<<'HTML'
<p class="lede">Forgot the tape? Enter your email and we will send a reset link. In this demo, mail is written to <code>storage/logs/mail.log</code>.</p>
{!! status !!}
{!! errors !!}
<form method="post" action="/forgot-password">
    <input type="hidden" name="_token" value="{{ csrf }}">
    <label>Email
        <input type="email" name="email" value="{{ email }}" required autofocus>
    </label>
    <button type="submit">Email reset link</button>
</form>
<p class="alt"><a href="/login">Back to sign in</a> · <a href="/">Home</a></p>
HTML, [
        'csrf' => $request->session()->token(),
        'email' => $oldString($request, 'email'),
        'errors' => $errorsBlock($request),
        'status' => $statusBlock($request),
    ]);

    return $authLayout('Forgot password', $content);
})->middleware([RedirectIfAuthenticated::class]);

$router->post('/forgot-password', function (Request $request): Response {
    $validated = $request->validate([
        'email' => 'required|email',
    ]);

    $status = Password::sendResetLink($validated);

    if ($status === PasswordBroker::RESET_LINK_SENT) {
        $request->session()->flash('status', 'We emailed a reset link. In this demo it lands in storage/logs/mail.log.');

        return Response::redirect('/forgot-password');
    }

    $request->session()->flashErrors([
        'email' => [$status === PasswordBroker::RESET_THROTTLED
            ? 'Please wait before requesting another reset link.'
            : "We can't find a user with that email address."],
    ]);
    $request->session()->flashInput(['email' => (string) $validated['email']]);

    return Response::redirect('/forgot-password');
})->middleware([RedirectIfAuthenticated::class]);

$router->get('/reset-password/{token}', function (string $token, Request $request) use ($template, $authLayout, $errorsBlock): Response {
    $email = $request->query('email');
    $email = is_string($email) ? $email : '';

    $content = $template->render(<<<'HTML'
<p class="lede">Choose a new password. The link expires after 60 minutes and works once.</p>
{!! errors !!}
<form method="post" action="/reset-password">
    <input type="hidden" name="_token" value="{{ csrf }}">
    <input type="hidden" name="token" value="{{ token }}">
    <label>Email
        <input type="email" name="email" value="{{ email }}" required>
    </label>
    <label>New password
        <input type="password" name="password" required>
    </label>
    <label>Confirm new password
        <input type="password" name="password_confirmation" required>
    </label>
    <button type="submit">Reset password</button>
</form>
<p class="alt"><a href="/forgot-password">Request a new link</a> · <a href="/login">Sign in</a></p>
HTML, [
        'csrf' => $request->session()->token(),
        'token' => $token,
        'email' => $email,
        'errors' => $errorsBlock($request),
    ]);

    return $authLayout('Reset password', $content);
})->middleware([RedirectIfAuthenticated::class]);

$router->post('/reset-password', function (Request $request): Response {
    $validated = $request->validate([
        'token' => 'required|string',
        'email' => 'required|email',
        'password' => 'required|string|min:8|confirmed',
    ]);

    $status = Password::reset($validated, static function (User $user, string $password): void {
        $user->setAttribute('password', Hash::make($password));
        $user->save();
    });

    if ($status === PasswordBroker::PASSWORD_RESET) {
        $request->session()->flash('status', 'Password reset. Sign in with your new password.');

        return Response::redirect('/login');
    }

    $request->session()->flashErrors([
        'email' => [$status === PasswordBroker::RESET_LINK_FAILED
            ? "We can't find a user with that email address."
            : 'This password reset link is invalid or has expired.'],
    ]);
    $request->session()->flashInput(['email' => (string) $validated['email']]);

    return Response::redirect('/forgot-password');
})->middleware([RedirectIfAuthenticated::class]);

$router->get('/email/verify', function (Request $request) use ($template, $authLayout, $statusBlock): Response {
    $user = Auth::user();

    if (! $user instanceof User) {
        return Response::redirect('/login');
    }

    if ($user->hasVerifiedEmail()) {
        return Response::redirect('/dashboard');
    }

    $content = $template->render(<<<'HTML'
<p class="lede">Your email address is not verified yet. In this demo, verification mail is written to <code>storage/logs/mail.log</code>.</p>
{!! status !!}
<form method="post" action="/email/verification-notification">
    <input type="hidden" name="_token" value="{{ csrf }}">
    <button type="submit">Email a verification link</button>
</form>
<p class="alt"><a href="/dashboard">Back to the dashboard</a></p>
HTML, [
        'csrf' => $request->session()->token(),
        'status' => $statusBlock($request),
    ]);

    return $authLayout('Verify your email', $content);
})->middleware([Authenticate::class]);

$router->post('/email/verification-notification', function (Request $request): Response {
    $user = Auth::user();

    if (! $user instanceof User) {
        return Response::redirect('/login');
    }

    if (! $user->hasVerifiedEmail()) {
        EmailVerification::send($user);
        $request->session()->flash('status', 'A fresh verification link was emailed. In this demo it lands in storage/logs/mail.log.');
    }

    return Response::redirect('/email/verify');
})->middleware([Authenticate::class]);

$router->get('/email/verify/{token}', function (string $token, Request $request) use ($template, $authLayout): Response {
    $email = $request->query('email');
    $email = is_string($email) ? $email : '';

    $verified = $email !== '' && EmailVerification::verify($email, $token);

    if (! $verified) {
        $content = $template->render(<<<'HTML'
<p class="lede">This verification link is invalid or has expired.</p>
<p class="alt"><a href="/email/verify">Request a new link</a> · <a href="/login">Sign in</a></p>
HTML, []);

        return $authLayout('Verification failed', $content);
    }

    if (Auth::check()) {
        $request->session()->flash('status', 'Email verified.');

        return Response::redirect('/dashboard');
    }

    $request->session()->flash('status', 'Email verified. Sign in.');

    return Response::redirect('/login');
});

$router->post('/logout', function (): Response {
    Auth::logout();

    return Response::redirect('/');
})->middleware([Authenticate::class]);

$router->get('/dashboard', function (Request $request) use ($template, $authLayout, $statusBlock): Response {
    $user = Auth::user();

    if (! $user instanceof User) {
        return Response::redirect('/login');
    }

    $verified = $user->hasVerifiedEmail();
    $verification = $verified
        ? ''
        : '<div class="notice">Your email is not verified. <a href="/email/verify">Verify it</a>.</div>';

    $content = $template->render(<<<'HTML'
<p class="lede">The session is signed, the cookie is rotated, the tape is yours.</p>
{!! status !!}
{!! verification !!}
<div class="card">
    <p><span>Name</span><strong>{{ name }}</strong></p>
    <p><span>Email</span><strong>{{ email }}</strong></p>
    <p><span>Email status</span><strong>{{ email_status }}</strong></p>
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
        'email_status' => $verified ? 'Verified' : 'Not verified',
        'id' => $user->getAuthIdentifier(),
        'csrf' => $request->session()->token(),
        'status' => $statusBlock($request),
        'verification' => $verification,
    ]);

    return $authLayout('Dashboard', $content);
})->middleware([Authenticate::class]);

$router->get('/auth/{provider}/redirect', function (string $provider, Request $request) use ($template, $authLayout): Response {
    try {
        $driver = Social::driver($provider);
        $state = bin2hex(random_bytes(16));

        $request->session()->put('oauth.state', $state);
        $request->session()->put('oauth.provider', $provider);

        return Response::redirect($driver->redirectUrl($state));
    } catch (SocialAuthenticationException|\InvalidArgumentException $exception) {
        $content = $template->render(<<<'HTML'
<p class="lede">{{ message }}</p>
<p class="alt"><a href="/login">Back to sign in</a> · <a href="/">Home</a></p>
HTML, ['message' => $exception->getMessage()]);

        return $authLayout('Social login unavailable', $content, 503);
    }
})->middleware([RedirectIfAuthenticated::class]);

$router->get('/auth/{provider}/callback', function (string $provider, Request $request) use ($template, $authLayout): Response {
    $failure = static function (string $message) use ($template, $authLayout): Response {
        $content = $template->render(<<<'HTML'
<p class="lede">{{ message }}</p>
<p class="alt"><a href="/login">Back to sign in</a> · <a href="/">Home</a></p>
HTML, ['message' => $message]);

        return $authLayout('Social login failed', $content, 400);
    };

    $state = $request->query('state');
    $expectedState = $request->session()->pull('oauth.state');
    $expectedProvider = $request->session()->pull('oauth.provider');

    if (! is_string($state) || ! is_string($expectedState) || ! hash_equals($expectedState, $state)) {
        return $failure('The social login state did not match. Start again from the sign-in page.');
    }

    if ($expectedProvider !== $provider) {
        return $failure('The social login provider did not match the redirect.');
    }

    $error = $request->query('error_description') ?? $request->query('error');

    if (is_string($error) && $error !== '') {
        return $failure('The provider refused the sign-in: '.$error);
    }

    $code = $request->query('code');

    if (! is_string($code) || $code === '') {
        return $failure('The provider did not return an authorization code.');
    }

    try {
        $driver = Social::driver($provider);
        $social = $driver->userFromCode($code);
    } catch (SocialAuthenticationException|\InvalidArgumentException $exception) {
        return $failure('Social authentication failed: '.$exception->getMessage());
    }

    if ($social->email === '') {
        return $failure('The provider did not share an email address.');
    }

    $user = User::query()->where('email', $social->email)->first();

    if (! $user instanceof User) {
        $user = User::create([
            'name' => $social->name !== '' ? $social->name : $social->nickname,
            'email' => $social->email,
            'password' => Hash::make(bin2hex(random_bytes(32))),
        ]);
    }

    if (! $user->hasVerifiedEmail()) {
        $user->markEmailAsVerified();
    }

    Auth::login($user);
    $request->session()->flash('status', 'Signed in with '.$driver->name().'.');

    return Response::redirect('/dashboard');
})->middleware([RedirectIfAuthenticated::class]);

$router->get('/live', function (Request $request) use ($template): Response {
    $messages = Broadcast::messages('notes');
    $last = $messages === [] ? 0 : $messages[count($messages) - 1]->id;

    return Response::html($template->render(<<<'HTML'
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Live notes</title>
    <style>
        body { font: 16px/1.6 ui-monospace, SFMono-Regular, Menlo, monospace; max-width: 720px; margin: 48px auto; padding: 0 24px; }
        li { margin: 4px 0; }
        form { display: flex; gap: 8px; margin-top: 24px; }
        input[name=body] { flex: 1; padding: 8px; }
    </style>
</head>
<body>
<h1>Live notes</h1>
<p>Server-Sent Events over append-only channel logs. No broker, no JavaScript framework.</p>
<ul id="notes"></ul>
<form method="POST" action="/notes">
    <input type="hidden" name="_token" value="{{ token }}">
    <input name="body" required maxlength="200" placeholder="Write a note">
    <button type="submit">Publish</button>
</form>
<p><a href="/notes-page">A paginated page response</a></p>
<script>
var last = {{ last }};
var list = document.getElementById('notes');
var source = new EventSource('/broadcast/notes?last=' + last);
source.addEventListener('note.published', function (message) {
    var note = JSON.parse(message.data);
    var item = document.createElement('li');
    item.textContent = '#' + note.id + ' ' + note.body;
    list.appendChild(item);
});
</script>
</body>
</html>
HTML, [
        'token' => $request->session()->token(),
        'last' => (string) $last,
    ]));
});

$router->post('/notes', function (Request $request): Response {
    $validated = $request->validate(['body' => 'required|string|min:2|max:200']);
    $next = (int) $request->session()->get('note_id', 0) + 1;
    $request->session()->put('note_id', $next);

    event(new NotePublished($next, (string) $validated['body']));

    return Response::redirect('/live');
});

$router->get('/broadcast/{channel}', function (Request $request, string $channel): Response {
    $manager = app(BroadcastManager::class);

    if (! $manager instanceof BroadcastManager) {
        throw new RuntimeException('The broadcast manager could not be resolved.');
    }

    $user = Auth::user();
    $user = is_object($user) ? $user : null;

    if (! $manager->authorize($channel, $user)) {
        return Response::text('Forbidden', 403);
    }

    $last = $request->header('Last-Event-ID') ?? $request->query('last', '0') ?? '0';
    $timeout = $request->query('timeout');

    return Response::text($manager->stream($channel, max(0, (int) $last), $timeout === null ? null : max(0, (int) $timeout)), 200, [
        'Content-Type' => 'text/event-stream',
        'Cache-Control' => 'no-cache',
        'X-Accel-Buffering' => 'no',
    ]);
});

$router->get('/notes-page', function (Request $request): Response {
    $page = max(1, (int) ($request->query('page') ?? '1'));
    $posts = Post::query()->orderBy('id')->paginate(perPage: 2, page: $page, path: '/notes-page');

    $items = [];

    foreach ($posts->items() as $post) {
        if ($post instanceof Post) {
            $items[] = ['id' => (int) $post->getKey(), 'title' => (string) $post->getAttribute('title')];
        }
    }

    return Page::make('Posts/Index', [
        'posts' => $items,
        'pagination' => $posts->toArray(),
    ])
        ->title('Posts as a page')
        ->fragment('summary', '<p>Showing {{ shown }} of {{ total }} posts, page {{ page }} of {{ last }}.</p>', [
            'shown' => (string) $posts->count(),
            'total' => (string) $posts->total(),
            'page' => (string) $posts->currentPage(),
            'last' => (string) $posts->lastPage(),
        ])
        ->toResponse($request);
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
