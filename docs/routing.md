# Routing

Routes live in `app/routes.php`, which returns a `Router`. The kernel resolves
that file once per request, matches the method and URI, runs the middleware and
calls the handler.

```php
use Laravel\Brainfuck\Http\Router;

$router = new Router();

$router->get('/', fn () => 'Hello from the tape.');
$router->post('/notes', [NoteController::class, 'store']);
$router->delete('/notes/{id}', fn (int $id) => "Deleted {$id}");

return $router;
```

## Verbs and parameters

`get`, `post`, `put`, `patch`, `delete`, `head`, `options` and `any` are
available. A `{name}` segment matches one path segment; the value is URL
decoded and injected into the handler by parameter name.

```php
$router->get('/blog/{id}', function (int $id): Response {
    // "42" from the URL becomes the integer 42.
});
```

Scalar route parameters are coerced to `int`, `float`, `bool` or `string` from
the handler's declared type. A parameter that cannot be coerced is a 500 in
debug mode and never silently becomes `0`. Declare a `Request` parameter
anywhere in the signature to receive the request object.

## Handlers

A handler is any callable. Return a `Response`, a string (sent as
`text/plain`), an array (sent as JSON), `null` (204), or a `Program`.

```php
use Laravel\Brainfuck\Builder;
use Laravel\Brainfuck\Program;
use Laravel\Brainfuck\Http\Response;

$router->get('/health', fn (): Response => Response::json(['status' => 'ok']));

// A checked-in Brainfuck program.
$router->get('/programs/hello', fn (): Response => Response::text(
    Laravel\Brainfuck\Bf::run(Program::fromFile(base_path('programs/hello.bf'))),
));

// The request body is the program's input.
$router->post('/echo', Builder::make()->cat()->program('echo'));
```

A raw string handler is a Brainfuck source, not a PHP function name. This is
deliberate: the shortest route in the framework is also a program.

## Responses

```php
Response::html($bytes);                 // text/html; charset=UTF-8
Response::text('ok');                   // text/plain
Response::json(['id' => 1], 201);
Response::redirect('/dashboard');       // 302
Response::notFound();                   // 404
Response::noContent();                  // 204
```

Header names and values are validated, so a value with a newline cannot inject
a second header. Cookies are attached with `withCookie()`.

## Middleware

Middleware is a class with `handle(Request $request, Closure $next): Response`,
or a closure with the same shape. Register it globally on the router, on a
group, or on one route:

```php
use Laravel\Brainfuck\Http\Middleware\Authenticate;

$router->middleware([StartSession::class, VerifyCsrfToken::class]);

$router->group('/admin', function (Router $router): void {
    $router->get('/', [AdminController::class, 'index']);
}, [Authenticate::class]);

$router->get('/guarded', $handler)->middleware([Authenticate::class]);
```

The demo registers `StartSession` and `VerifyCsrfToken` globally when a
foundation application is bootstrapped. `VerifyCsrfToken` accepts the token in
`_token` or `X-CSRF-TOKEN`, rejects state-changing requests without it with a
419, and skips `/echo`, `/api/*` and `/guarded`.

Built-in middleware:

| Class | Behaviour |
|---|---|
| `StartSession` | Starts the file session, saves it, queues the session cookie |
| `VerifyCsrfToken` | 419 for unsafe requests without a valid token |
| `Authenticate` | Redirects guests to `/login`, 401 for JSON requests |
| `RedirectIfAuthenticated` | Sends signed-in users to `/dashboard` |
| `ValidateSignature` | 403 for missing, tampered or expired signed URLs |

## 404, 405 and HEAD

- No matching URI runs `$router->fallback()` if one is registered, otherwise a
  plain 404.
- A URI that exists under another method returns 405 with an `Allow` header.
- `HEAD` is dispatched to the matching `GET` route and the body is stripped;
  `Content-Length` is kept for cacheable responses.
- Middleware exceptions that render pages (`ValidationException`,
  `AuthorizationException`) are resolved inside the pipeline, so the session
  middleware still saves flashed errors before the redirect leaves the kernel.

## Inspecting routes

```bash
php artisan route:list
```

The table shows the method, URI, whether the handler is a closure, a program or
a class method, and how many middleware wrap it.
