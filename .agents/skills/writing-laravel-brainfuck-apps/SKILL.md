# Writing Laravel Brainfuck apps

Use this skill when building an application on Laravel Brainfuck.

## Shape of an app

- `app/routes.php` returns a `Laravel\Brainfuck\Http\Router`.
- Handlers are PHP callables, `Program`s, or BF-source strings.
- Views go through `Bf::render($template, $data)`; do not echo HTML directly if
  the page is meant to be a Brainfuck-rendered view.
- A `Program` handler receives the raw request body as its input and its byte
  output becomes the response body.

## Patterns

```php
// Static page, compiled to Brainfuck
$router->get('/', fn () => Response::html(Bf::render($html)));

// Dynamic page, still compiled to Brainfuck
$router->get('/hello/{name}', fn (string $name) =>
    Response::html(Bf::render('<h1>Hello, {{ name }}!</h1>', ['name' => $name]))
);

// Raw Brainfuck handler: echo the request body
$router->post('/echo', Builder::make()->cat()->program('echo'));

// JSON stays on the host
$router->get('/health', fn () => Response::json(['status' => 'ok']));
```

## Rules

- A `{{ value }}` placeholder consumes one NUL-terminated value at runtime.
- Values may not contain NUL; escape before the tape, not after.
- Every program is bounded by the step limit; do not disable it for convenience.
- Test the route with `Request::create()` and assert the response body.
- Run `composer check`; a green tape is the only review that matters.
