# Laravel Brainfuck

**The full-stack Brainfuck framework. Batteries included. Sanity optional.**

Laravel Go brought the framework to Go. Laravel Rust brought it to Rust.
Laravel Brainfuck brings it to the only language with no dependencies, no type
system, and no quarterly roadmap: eight instructions and a 30,000-cell tape.

This is a real framework, not a landing page. Routing, middleware, request and
response objects, a service container, configuration, a PDO database layer with
models, migrations and relations, sessions, CSRF protection, validation,
password hashing, authentication, gates and policies, HTML-escaping views, a
template compiler, an ahead-of-time Brainfuck-to-PHP compiler, an artisan-style
CLI, a development server, and a PHPUnit suite that proves the whole thing works.

> The framework is PHP. The application logic is Brainfuck. Obviously.

## Requirements

- PHP 8.2 or newer
- Composer
- PDO SQLite (bundled with PHP); MySQL and PostgreSQL are configuration options
- No services, no queues, no mercy

## Quick start

```bash
composer install
cp .env.example .env
php artisan migrate --seed
php artisan bf:serve
```

Open <http://127.0.0.1:8000>, then visit <http://127.0.0.1:8000/blog> for a
SQLite-backed page rendered by a Brainfuck template. The seeded account is
`demo@example.com` / `password`; sign in at `/login`, register at `/register`,
and land on the protected `/dashboard`.

```bash
php artisan route:list
php artisan bf:run programs/hello.bf
php artisan bf:eval '++++++++[>+<-]>+.' --input=''
php artisan bf:compile programs/hello.bf --output=programs/hello.min.bf
```

## A route

```php
use Laravel\Brainfuck\Bf;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Router;

$router = new Router();

$router->get('/hello/{name}', function (string $name) {
    return Response::html(
        Bf::render('<h1>Hello, {{ name }}!</h1>', ['name' => $name])
    );
});

return $router;
```

A handler is a normal PHP callable. Route parameters are injected by name and
coerced to their declared scalar type. Return a `Response`, a string, an array
(JSON), or a `Program` to run on the tape.

Handlers can also be raw Brainfuck:

```php
use Laravel\Brainfuck\Builder;

// Echo the request body back to the client, one byte at a time.
$router->post('/echo', Builder::make()->cat()->program('echo'));
```

## Brainfuck Blade

`Bf::render()` compiles the template to a Brainfuck program, caches it by template
string, feeds one NUL-terminated value per placeholder into the tape, and runs it.

```php
Bf::render('Hello, {{ name }}!', ['name' => 'Augusto']);
// Hello, Augusto!
```

- `{{ name }}` HTML-escapes the value before it becomes bytes.
- `{!! name !!}` does not.
- `@{{ name }}` renders the literal delimiter.
- Values are consumed in placeholder order; repeated placeholders consume a value
  each time.
- NUL bytes in values are rejected, because NUL is the separator and boundaries
  matter.

A template compiles to Brainfuck that looks like this:

```brainfuck
[-]++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++.+++++++++++++++++++++++++++++.+++++++..+++.-------------------------------------------------------------------.------------.,[.,]+++++++++++++++++++++++++++++++++.
```

Static text becomes optimal `+`/`-` runs. Each placeholder becomes `,[.,]`: read a
byte, echo it, repeat until NUL. The compiled program is a normal `Program` and can
be run anywhere.

## Database and models

The host provides the database the way Go and Rust runtimes do; the application
reads it and renders it through Brainfuck.

```php
use App\Models\Post;

$post = Post::create([
    'title' => 'The tape remembers',
    'body' => 'SQLite does too.',
    'published_at' => date('Y-m-d H:i:s'),
]);

$recent = Post::query()
    ->where('published_at', '<=', date('Y-m-d H:i:s'))
    ->orderBy('id', 'desc')
    ->limit(10)
    ->get();

echo $post->comments()->count(); // HasMany
```

- `Connection` wraps PDO for SQLite, MySQL and PostgreSQL with bound values and
  driver-aware identifier quoting.
- `QueryBuilder` supports selects, `where`/`orWhere`, `whereIn`, null checks,
  ordering, limits, offsets, inserts, updates, deletes, counts and existence.
- `Schema\Builder` and `Blueprint` create and alter tables, indexes and timestamps.
- `Migrator` runs anonymous-class migration files in batches with rollback and
  status.
- `Model` provides fillable attributes, casts, timestamps, dirty tracking,
  `find`/`create`/`save`/`update`/`delete`, and `HasMany` / `BelongsTo` relations.
- `Seeder` runs database seeders; the demo ships with `PostSeeder` and
  `UserSeeder`.

```bash
php artisan migrate
php artisan migrate:rollback --step=1
php artisan migrate:status
php artisan migrate:fresh --seed
php artisan db:seed
php artisan make:migration create_posts_table
php artisan make:model Post
php artisan about
```

Configuration lives in `config/app.php` and `config/database.php`, with `.env`
overrides. SQLite is the default and needs no server.

## Sessions, validation and auth

Sessions use a filesystem driver by default and are started by middleware. The
cookie is HTTP-only, the id is rotated on login and logout, and flash data
survives exactly one redirect.

```php
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;

$router->post('/posts', function (Request $request) {
    $data = $request->validate([
        'title' => 'required|string|min:3|max:120',
        'email' => 'required|email|unique:users,email',
        'body' => 'nullable|string',
    ]);

    $request->session()->flash('status', 'Post saved.');

    return Response::redirect('/blog');
});
```

- `Session\Store` — attributes, flash data, old input, errors and the CSRF token.
- `Session\FileHandler` + `Session\Manager` — persistence, expiry, garbage
  collection and id rotation.
- `Http\Cookie` + `Http\CookieJar` — validated cookies queued onto the response,
  with multiple `Set-Cookie` headers preserved.
- `StartSession` and `VerifyCsrfToken` middleware — cookie round-trip and 419
  rejection for state-changing requests, with `_token` or `X-CSRF-TOKEN`.
- `Validation\Validator` — required, string, integer, numeric, boolean, accepted,
  email, url, ip, date, array, json, alpha, alpha_dash, alpha_num, uuid, min,
  max, size, between, confirmed, same, different, in, not_in, regex, unique and
  exists.
- `Hashing\Hasher` — bcrypt or argon2id through PHP's `password_*` API.
- `Auth\SessionGuard` + `EloquentUserProvider` — attempt, login, logout,
  remember-me tokens (stored hashed) and credential rehashing.
- `Auth\Access\Gate` — closure abilities, policies, `before`, `any`/`none`, and
  `AuthorizationException` rendered as 403 or JSON.
- `Authenticate` and `RedirectIfAuthenticated` middleware.

```php
use App\Models\User;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Support\Facades\Auth;
use Laravel\Brainfuck\Support\Facades\Gate;

if (Auth::attempt(['email' => $email, 'password' => $password], remember: true)) {
    return Response::redirect('/dashboard');
}

Gate::define('manage-tape', fn (User $user): bool => $user->email === 'admin@example.com');
Gate::authorize('manage-tape');
```

The demo's login, registration and dashboard pages are Brainfuck templates; the
form posts are CSRF-protected and the credentials never leave the host runtime.
Password reset and email verification are built on the mail layer:
`Password::sendResetLink()`, `Password::reset()` and `EmailVerification::send()`
store SHA-256 token hashes, expire them and consume them once.

## Cache, storage and mail

Cache stores implement `Cache\Store` and are resolved through
`CacheManager`: in-memory `array`, atomic `file`, and `database` backed by the
`cache` table. Repositories add prefixes, `remember`, `pull` and `add`.

```php
use Laravel\Brainfuck\Support\Facades\Cache;
use Laravel\Brainfuck\Support\Facades\Mail;
use Laravel\Brainfuck\Support\Facades\Storage;

Cache::put('landing', $html, 60);
$html = Cache::remember('landing', 60, fn () => renderLanding());

Storage::disk('public')->put('avatars/user.png', $contents);
$url = Storage::disk('public')->url('avatars/user.png');

Mail::to('user@example.com')->send(new WelcomeEmail($user));
```

- `Cache\ArrayStore`, `FileStore`, `DatabaseStore` and `Repository`; `Cache`
  facade and `cache()` helper.
- `Filesystem\Filesystem` and `FilesystemManager` with local disks, atomic
  writes, directory listings, copy/move/delete, and path-traversal rejection.
- `Http\UploadedFile` with `file`, `image`, `mimes` and `max` validation rules.
- `Mail\Mailer`, `Mailable`, `Message`, MIME rendering, and `array`, `log` and
  real `smtp` transports (STARTTLS, AUTH LOGIN, dot-stuffing).
- `Mail\Messages\ResetPassword` and `VerifyEmail` mailables used by the demo.

### Notifications

Notifications choose their own channels. `mail` uses the mail layer and
`database` stores a row in the `notifications` table; custom channels can be
registered on the sender.

```php
use App\Models\User;
use Laravel\Brainfuck\Mail\Message;
use Laravel\Brainfuck\Notifications\Notification;

final class InvoicePaid extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): Message
    {
        return (new Message())->subject('Invoice paid')->text('Thanks.');
    }

    public function toDatabase(object $notifiable): array
    {
        return ['invoice' => 42];
    }
}

$user->notify(new InvoicePaid());
$user->unreadNotificationCount();
```

`Notifiable` adds `notify()`, `notifications()`, `unreadNotifications()` and
`unreadNotificationCount()` to a model. `DatabaseNotification::markAsRead()`
and `markAsUnread()` flip the read timestamp.

### Signed URLs and the HTTP client

`UrlSigner` signs a URL with HMAC-SHA256 and an optional expiry;
`ValidateSignature` turns a missing, tampered or expired signature into a 403
page or JSON response.

```php
use Laravel\Brainfuck\Http\Middleware\ValidateSignature;
use Laravel\Brainfuck\Http\UrlSigner;

$url = app(UrlSigner::class)->sign('/downloads/tape.txt', time() + 300);
$router->get('/downloads/tape.txt', $handler)->middleware([ValidateSignature::class]);
```

`Http\Client\Client` speaks HTTP through PHP's stream wrapper. It supports all
verbs, JSON and form bodies, bearer and basic auth, timeouts, redirects and
retries, and exposes status, headers, body and JSON helpers.

```php
use Laravel\Brainfuck\Support\Facades\Http;

$response = Http::withToken($token)
    ->post('https://api.example.com/users')
    ->asJson(['name' => 'Tape'])
    ->retry(2)
    ->send();

$user = $response->throw()->json();
```

### Social login

`Auth\Social` implements the OAuth 2.0 authorization-code flow for GitHub and
Google. `SocialManager` is configured by `config/services.php`; drivers are
resolved through `Social::driver()` and can be extended at runtime.

```php
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Support\Facades\Social;

$driver = Social::driver('github');
return Response::redirect($driver->redirectUrl($state));

$profile = $driver->userFromCode($code);
$user = User::query()->where('email', $profile->email)->first();
```

The demo exposes `/auth/{provider}/redirect` and `/auth/{provider}/callback`,
verifies the session state, links or creates the user, marks the email verified
and signs them in. Providers without credentials render a 503 page instead of
pretending to work.

## The HTTP kernel

```php
use Laravel\Brainfuck\Http\Kernel;
use Laravel\Brainfuck\Http\Request;

$kernel = new Kernel($router, debug: true);
$response = $kernel->handle(Request::fromGlobals());

$response->send();
```

Included:

- `{parameter}` routing with URL decoding, groups and nested prefixes
- Global, group and route middleware (closures or objects)
- 404 fallback, 405 with `Allow`, and `HEAD` dispatched to `GET` with the body stripped
- Reflection-based handler injection (`Request`, route parameters, scalar casts, defaults)
- JSON, redirects, no-content responses, header-injection validation
- Debug and production exception responses

## The tape

- 30,000 cells, unsigned 8-bit, wrapping
- Pointer starts at 0; leaving the tape throws `TapeException`
- Input is bytes; EOF reads as `0`
- Unmatched brackets throw `SyntaxException`
- A 10,000,000-step limit throws `StepLimitException`
- The parser folds runs, drops comments, and turns odd-delta clear loops into a single `CLEAR`
- The compiler emits PHP closures with tape bounds and loop guards intact

```php
use Laravel\Brainfuck\Machine;

$machine = new Machine();
echo $machine->run('++++++++[>+<-]>+.'); // "\x09"
```

## The compiler

```php
use Laravel\Brainfuck\Compiler;

$compiled = (new Compiler())->compile('++++++++[>+<-]>+.');
echo $compiled->run(); // "\x09"
```

`Compiler::optimize()` canonicalises a program (folds, clear loops, no comments),
and `CompiledProgram` reproduces the interpreter byte-for-byte. The compiler is
useful when the same program runs many times; the interpreter is useful when you
want to watch the tape suffer.

## CLI

```
php artisan bf:run <file> [--input=...] [--limit=...]
php artisan bf:eval <code> [--input=...]
php artisan bf:compile <file> [--output=...]
php artisan bf:serve [--host=...] [--port=...] [--docroot=...]
php artisan bf:route:list
php artisan migrate [--seed]
php artisan migrate:rollback [--step=...]
php artisan migrate:status
php artisan migrate:fresh [--seed]
php artisan db:seed [--class=...]
php artisan make:migration <name>
php artisan make:model <name>
php artisan about
php artisan bf:hello
```

`bin/brainfuck` works without the artisan shim.

## Testing

```bash
composer test        # PHPUnit
composer analyse     # PHPStan level 8, src/
composer check       # both
```

The suite covers the parser, interpreter, compiler parity, template escaping and
caching, routing, middleware, handler injection, error handling, sessions,
cookies, CSRF, validation, hashing, authentication, gates, the CLI, and the demo
application over real HTTP semantics.

End-to-end verification against a real server and the real CLI:

```bash
bash scripts/smoke.sh
bash scripts/cli-smoke.sh
bash scripts/serve-smoke.sh
bash scripts/auth-smoke.sh
```

## Architecture

```
Request ──▶ Kernel ──▶ Router ──▶ middleware ──▶ handler
                                                    │
                                          Program / BF source
                                                    │
                                              Machine / Compiler
                                                    │
                                                  bytes
                                                    │
Response ◀──────────────────────────────────────────┘
```

- `src/Parser.php` — Brainfuck to validated IR
- `src/Machine.php` — the interpreter
- `src/Compiler.php` — IR to PHP source
- `src/Builder.php` — fluent emitter for generated programs
- `src/Template.php` — Brainfuck Blade
- `src/Support/` — container, environment, string helpers, facades
- `src/Config/` — dot-notation configuration repository
- `src/Foundation/Application.php` — bootstrap, paths, container, config
- `src/Database/` — connections, query builder, schema, migrations, models,
  relations, seeders
- `src/Session/` — file-backed session store and manager
- `src/Validation/` — rule-based validator and validation exceptions
- `src/Hashing/` — password hashing
- `src/Auth/` — guards, user providers, gates, policies, password brokers,
  email verification and OAuth drivers
- `src/Cache/` — array, file and database stores plus repositories
- `src/Filesystem/` — local disks and path-safe file operations
- `src/Mail/` — messages, mailables, MIME rendering and transports
- `src/Notifications/` — notification channels, database notifications and the
  `Notifiable` trait
- `src/Http/` — request, response, routing, kernel, cookies, uploads, signed
  URLs, middleware and the HTTP client
- `src/Console/Application.php` — the CLI
- `app/` — demo application, models, and routes
- `config/` — application and database configuration
- `database/` — migrations and seeders
- `programs/` — checked-in programs, including Hello World and cat

## FAQ

**Do I need to know Brainfuck?**
No. Nobody does.

**Is it production ready?**
It is production. Readiness is a social construct.

**Can I use React?**
You can serve HTML. React can render HTML. The tape remains unbothered.

**How do I debug?**
Add `+` until it works. If it still fails, add `-`. If it never stops, the step
limit will file an incident.

**Why?**
Laravel Go and Laravel Rust already asked the question. We answered it at the
lowest possible level.

## Credits

Inspired by [Laravel Go](https://laravel.com/go) and [Laravel Rust](https://laravel.com/rust).
Not affiliated with Laravel. Obviously.

MIT licensed. The blame is transferable.
