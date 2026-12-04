# Laravel Brainfuck documentation

Laravel Brainfuck is a full-stack web framework whose application language is
Brainfuck. PHP is the runtime: it owns PDO, hashing, queues, mail and the HTTP
socket, the same way the Go and Rust runtimes own their standard libraries.
Brainfuck owns the parts that make an application an application: route
handlers, jobs, workflows and every rendered view.

This page is the index. Every guide assumes the demo application in this
repository, so the examples run as written after `composer install` and
`php artisan migrate --seed`.

## Start here

| Guide | What it covers |
|---|---|
| [Installation](installation.md) | Requirements, first boot, environment, directory layout |
| [Routing](routing.md) | Handlers, parameters, groups, middleware, responses |
| [Views](views.md) | Brainfuck Blade, escaping, compiled templates |
| [Database](database.md) | Connections, query builder, models, migrations, seeders, factories |
| [Authentication](auth.md) | Sessions, CSRF, validation, guards, gates and policies |
| [Queues](queues.md) | Jobs, workers, retries, failed jobs, queued notifications |
| [Workflows](workflows.md) | Durable multi-step runs, checkpoints, sleeps, recovery |
| [Broadcasting](broadcasting.md) | Events, channels, Server-Sent Events, live pages |
| [Testing](testing.md) | The test client, database assertions, factories, generators, smoke scripts |

## The framework in one minute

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

The handler is ordinary PHP. `Bf::render()` compiles the template to a
Brainfuck program, feeds the values to the tape and returns the bytes. A
handler may also be a `Program` or a raw Brainfuck string; then the request
body is the tape input.

## The two languages

- **PHP (host).** HTTP, routing, sessions, SQL, hashing, queues, mail, the
  scheduler, the CLI and the test runner. Infrastructure that cannot sensibly
  be expressed in eight instructions lives here.
- **Brainfuck (application).** Views, programmable routes and jobs. Templates
  compile to Brainfuck; nothing falls back to a PHP template engine.

The contract between them is a response. PHP prepares data, Brainfuck turns it
into bytes, and the kernel writes the bytes to the socket.

## Conventions used in these guides

- PHP 8.2+, `declare(strict_types=1)`, namespace `Laravel\Brainfuck\`.
- The demo application lives in `app/`, configuration in `config/`, schema in
  `database/`.
- Every public API has a test. `composer check` runs PHPUnit and PHPStan level
  8 over `src/`.

Back to the [project README](../README.md).
