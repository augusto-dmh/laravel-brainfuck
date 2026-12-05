<p align="center"><a href="https://laravel.com" target="_blank"><img src="docs/logo.svg" width="420" alt="Laravel Brainfuck"></a></p>

<p align="center">
<a href="https://packagist.org/packages/laravel/brainfuck"><img src="https://img.shields.io/badge/version-1.0.0-ff2d20" alt="Version 1.0.0"></a>
<a href="https://www.php.net"><img src="https://img.shields.io/badge/php-8.2%2B-777bb4" alt="PHP 8.2+"></a>
<a href="composer.json"><img src="https://img.shields.io/badge/phpstan-level%208-2f9e44" alt="PHPStan level 8"></a>
<a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-4c6ef5" alt="MIT license"></a>
<a href="https://augusto-dmh.github.io/laravel-brainfuck/"><img src="https://img.shields.io/badge/site-live-ff2d20" alt="Live site"></a>
<a href="docs/README.md"><img src="https://img.shields.io/badge/docs-read%20the%20tape-ff2d20" alt="Documentation"></a>
</p>

## About Laravel Brainfuck

Laravel Brainfuck is a full-stack web application framework. PHP is the runtime;
Brainfuck is the application language. Every web application needs routing,
sessions, a database, queues, mail, views and tests. Laravel Brainfuck provides
them, so you can spend your time on what your application does — on a 30,000-cell
tape, eight instructions at a time.

Laravel Go brought the framework to Go. Laravel Rust brought it to Rust.
Laravel Brainfuck brings it to the only language with no dependencies, no type
system and no quarterly roadmap.

This repository is both the framework (`src/`) and a complete demo application
(`app/`, `config/`, `database/`, `public/`). The demo's landing page is itself a
compiled Brainfuck template. Version **1.0.0** ships the whole stack.

The documentation site is live at
<https://augusto-dmh.github.io/laravel-brainfuck/>.

Laravel Brainfuck handles the work that most web applications share, such as:

- [Routing](docs/routing.md) to handlers that return a response, with
  [middleware](docs/routing.md#middleware) for routes and groups.
- Requests that read a query string, a form, a JSON body and
  [uploaded files](docs/routing.md) through one set of methods.
- [Sessions and CSRF protection](docs/auth.md#sessions-and-csrf), flash data,
  old input and validation errors.
- [Validation](docs/auth.md#validation) with 30 rules, custom messages and
  `unique`/`exists` checks bound to the database.
- [Brainfuck Blade views](docs/views.md) that compile templates to Brainfuck,
  with automatic HTML escaping and no PHP template shortcut.
- A [database layer](docs/database.md) with a query builder, models, casts,
  relations, migrations, seeders and [model factories](docs/database.md#seeders-and-factories)
  for SQLite, MySQL and PostgreSQL.
- [Authentication](docs/auth.md) with sessions, remember-me, password reset,
  email verification, social login, gates and policies.
- Mail, [notifications](docs/queues.md#queued-notifications), signed URLs, cache,
  storage and an HTTP client.
- [Queues](docs/queues.md) on the database or in-process, retries, failed jobs,
  timeouts, graceful shutdown, queued listeners and queued notifications.
- [Durable workflows](docs/workflows.md) with checkpoints, sleeps, Brainfuck
  steps and crash recovery.
- [Scheduling](docs/queues.md#scheduling) with a five-field cron parser,
  overlap locks and `schedule:run` / `schedule:work`.
- [Events and broadcasting](docs/broadcasting.md) over Server-Sent Events, with
  private and presence channel authorization.
- [Inertia-style pages and fragments](docs/broadcasting.md#pages-fragments-and-pagination),
  plus pagination.
- A [test client](docs/testing.md), database assertions, factories and `make:*`
  generators.
- An artisan-style CLI, a Brainfuck REPL and a development server.

> The framework is PHP. The application logic is Brainfuck. Obviously.

## Getting started

Install PHP 8.2 or newer and Composer, then:

```bash
composer install
cp .env.example .env
php artisan migrate --seed
php artisan bf:serve
```

Your application is now running at <http://127.0.0.1:8000>. The landing page is
rendered by Brainfuck; `/blog` reads SQLite through models and renders the rows
with the same template engine. The seeded account is `demo@example.com` with the
password `password`; sign in at `/login`, register at `/register`, and open the
protected `/dashboard`.

```bash
php artisan about
php artisan route:list
php artisan db:show
php artisan bf:run programs/hello.bf
php artisan bf:eval '++++++++[>+<-]>+.'
php artisan bf:compile programs/hello.bf --output=programs/hello.min.bf
php artisan blog:digest
```

The [installation guide](docs/installation.md) covers requirements, environment
variables, the directory layout and running the application in production.

## A route

```php
use Laravel\Brainfuck\Bf;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Router;

$router = new Router();

$router->get('/hello/{name}', function (string $name): Response {
    return Response::html(Bf::render('Hello, {{ name }}!', ['name' => $name]));
});

return $router;
```

A handler is a normal PHP callable. Route parameters are injected by name and
coerced to their declared scalar type. Return a `Response`, a string, an array
(JSON), or a `Program`. A handler can also be raw Brainfuck, in which case the
request body becomes the program's input:

```php
use Laravel\Brainfuck\Builder;

$router->post('/echo', Builder::make()->cat()->program('echo'));
```

## The two languages

- **PHP owns the host.** HTTP, routing, sessions, SQL, hashing, queues, mail,
  the scheduler, the CLI and the test runner. Infrastructure that cannot
  sensibly be written in eight instructions lives here, the way Go and Rust run
  their own standard libraries.
- **Brainfuck owns the application.** Views, programmable routes, jobs and
  workflow steps. Templates compile to Brainfuck; nothing falls back to PHP.

```brainfuck
[-]++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++.+++++++++++++++++++++++++++++.+++++++..+++.-------------------------------------------------------------------.------------.,[.,]+++++++++++++++++++++++++++++++++.
```

That is the compiled form of `Hello, {{ name }}!` — static text as optimal
`+`/`-` runs, each placeholder as `,[.,]`. The full rule set is in
[SPEC.md](SPEC.md).

## Learning Laravel

The [documentation](docs/README.md) covers each part of the framework with
examples from the demo application. If you are new, start with
[Installation](docs/installation.md) and [Routing](docs/routing.md), then open
[Views](docs/views.md) and [Database](docs/database.md).

| Guide | What it covers |
|---|---|
| [Installation](docs/installation.md) | Requirements, first boot, environment, production |
| [Routing](docs/routing.md) | Handlers, parameters, middleware, responses |
| [Views](docs/views.md) | Brainfuck Blade, escaping, caching |
| [Database](docs/database.md) | Query builder, models, migrations, factories |
| [Authentication](docs/auth.md) | Sessions, CSRF, validation, guards, policies |
| [Queues](docs/queues.md) | Jobs, workers, retries, queued notifications |
| [Workflows](docs/workflows.md) | Durable runs, checkpoints, recovery |
| [Broadcasting](docs/broadcasting.md) | Events, channels, SSE, live pages |
| [Testing](docs/testing.md) | Test client, assertions, factories, smoke scripts |

## Testing

```bash
composer test        # PHPUnit
composer analyse     # PHPStan level 8 over src/
composer check       # both
```

Every public API is covered, and no test is allowed to weaken to pass. The demo
is verified against a real server as well:

```bash
bash scripts/smoke.sh
bash scripts/auth-smoke.sh
bash scripts/cli-smoke.sh
bash scripts/serve-smoke.sh
bash scripts/http-client-smoke.sh
bash scripts/queue-smoke.sh
bash scripts/phase5-smoke.sh
```

The [testing guide](docs/testing.md) covers the test client, `actingAs()`,
uploads, queued work and the generators.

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

| Path | Responsibility |
|---|---|
| `src/Parser.php`, `Machine.php`, `Compiler.php`, `Builder.php` | The tape: parse, run, compile, emit |
| `src/Template.php` | Brainfuck Blade |
| `src/Support/`, `src/Config/`, `src/Foundation/` | Container, environment, configuration, bootstrap |
| `src/Http/` | Request, response, routing, kernel, cookies, uploads, client |
| `src/Database/` | Connections, query builder, schema, models, relations, factories |
| `src/Auth/` | Guards, providers, gates, policies, passwords, verification, OAuth |
| `src/Cache/`, `src/Filesystem/`, `src/Mail/`, `src/Notifications/` | Cache, disks, mail and notifications |
| `src/Queue/`, `src/Workflow/`, `src/Schedule/` | Jobs, workers, durable runs, cron |
| `src/Events/`, `src/Broadcasting/`, `src/Page/` | Events, SSE channels, pages, pagination |
| `src/Console/`, `src/Testing/` | CLI, REPL, test client |
| `app/`, `config/`, `database/`, `public/`, `programs/` | The demo application |

## Contributing

Contributions are welcome. The local rules are short:

- PHP 8.2+, `declare(strict_types=1)`, namespace `Laravel\Brainfuck\`.
- No production dependencies. PHPUnit and PHPStan are dev-only.
- Brainfuck semantics are binding and documented in [SPEC.md](SPEC.md).
- Every new public API needs a test; no stubs, TODOs or fake drivers.
- Run `composer check` and the smoke scripts before opening a pull request.

## Security vulnerabilities

Please report security issues privately through the repository's security
advisories rather than a public issue. Include the affected version, a minimal
reproduction and the impact. We will answer as quickly as the tape allows.

## Credits

Inspired by [Laravel Go](https://github.com/laravel/go) and
[Laravel Rust](https://github.com/laravel/rust). Not affiliated with Laravel.
Obviously.

## License

Laravel Brainfuck is open-source software licensed under the
[MIT license](LICENSE).

The blame is transferable.
