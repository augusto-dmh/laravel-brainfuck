# Laravel Brainfuck — engineering specification

**Mission.** A real, working, full-stack web framework in the spirit of Laravel Go and
Laravel Rust, except the application layer is Brainfuck. The PHP host is the runtime
(the way Go's runtime hosts Go apps); route handlers, views and HTTP responses are
produced by executing Brainfuck programs. No fake features, no TODOs, no stubs.

**Stack.** PHP 8.2+, zero production dependencies, PHPUnit 11 for tests, PHPStan level 8
for `src`. Namespace `Laravel\Brainfuck\`. Strict types everywhere. PSR-4.

**Layout.**

```
src/
  Op.php                    parser IR opcode
  Parser.php                source -> validated, folded IR
  Machine.php               IR interpreter
  Program.php               immutable BF program value object
  Compiler.php              BF -> PHP source compiler + optimizer
  CompiledProgram.php       runnable compiled program
  Builder.php               fluent BF program builder
  Template.php              "Brainfuck Blade" template compiler
  Bf.php                    static convenience API
  Exception/                BrainfuckException, SyntaxException, TapeException, StepLimitException
  Http/                     Request, Response, Route, Router, Kernel
  Console/Application.php   artisan-style CLI
bin/brainfuck               CLI entrypoint
app/                        demo application (routes, views)
public/index.php            HTTP entrypoint for `php -S`
programs/                   checked-in .bf programs
tests/Unit, tests/Feature
```

## Round 1 file ownership

| Agent | Owns |
|---|---|
| Core engine | `src/Op.php`, `src/Parser.php`, `src/Machine.php`, `src/Compiler.php`, `src/CompiledProgram.php`, `tests/Unit/ParserTest.php`, `tests/Unit/MachineTest.php`, `tests/Unit/CompilerTest.php` |
| Views | `src/Builder.php`, `src/Template.php`, `tests/Unit/BuilderTest.php`, `tests/Unit/TemplateTest.php` |
| HTTP | `src/Http/Request.php`, `src/Http/Response.php`, `src/Http/Route.php`, `src/Http/Router.php`, `src/Http/Kernel.php`, `tests/Feature/HttpTest.php` |

Do not edit files outside your ownership. The lead owns `Program.php`, exceptions,
`Bf.php`, CLI, demo app, README and integration. Do not run `composer install` or edit
`composer.json` / `phpunit.xml`. Dependencies are installed already.

## Brainfuck semantics (binding)

- Eight commands: `> < + - . , [ ]`. Every other byte is a comment.
- Tape: 30,000 cells by default, each an unsigned 8-bit integer, wrapping on overflow.
- Pointer starts at 0. Moving below 0 or at/above the tape size throws `TapeException`.
- Input: bytes. Reading past the end yields 0. EOF is not an error.
- Output: bytes. The result is a PHP binary string.
- Unmatched `[` or `]` throws `SyntaxException` with a useful message and position.
- `[` is `JUMP_IF_ZERO`: when the current cell is 0, jump to the matching `]` and continue
  after it. `]` is `JUMP_IF_NON_ZERO`: when the current cell is non-zero, jump back to its
  matching `[` (which re-tests). Otherwise continue.
- A step is one executed IR operation. Exceeding the step limit throws
  `StepLimitException`. Default limit: 10,000,000. `steps()` reports the last run's count.
- Programs are stateless between runs.

## `Op` and `Parser` contract

```php
final class Op
{
    public const ADD = 1;              // arg = signed delta applied to current cell
    public const MOVE = 2;             // arg = signed pointer delta
    public const OUTPUT = 3;           // arg = 0
    public const INPUT = 4;            // arg = 0
    public const JUMP_IF_ZERO = 5;     // pair = index of matching JUMP_IF_NON_ZERO
    public const JUMP_IF_NON_ZERO = 6; // pair = index of matching JUMP_IF_ZERO
    public const CLEAR = 7;            // current cell := 0; pair = matching closing bracket
    public function __construct(
        public readonly int $type,
        public readonly int $arg = 0,
        public int $pair = -1,
    ) {}
}

final class Parser
{
    /** @return list<Op> */
    public function parse(string $code): array;
}
```

Parser requirements:

1. Validate brackets while scanning; unmatched brackets are syntax errors.
2. Fold consecutive `+`/`-` into one `ADD` with a signed net delta (may be any int) and
   consecutive `>`/`<` into one `MOVE`. Drop net-zero runs.
3. Recognise clear loops: after folding, a `[` whose body is a single `ADD` with an **odd**
   net delta and whose `]` is immediately after it becomes `CLEAR`. Keep the body and
   closing op in the list (unreachable) so existing indices stay valid; set `pair` on the
   `CLEAR` to the closing `]` index. Machine and compiler skip to `pair + 1`.
4. Set `pair` on both bracket ops. Return a re-indexed list starting at 0.
5. Empty/comment-only input returns `[]`.

## `Machine`

```php
final class Machine
{
    public function __construct(
        ?Parser $parser = null,
        int $cells = 30000,
        int $stepLimit = 10_000_000,
    ) {}
    public function run(string $code, string $input = ''): string;
    public function execute(Program $program, string $input = ''): string;
    public function steps(): int;
    public function cells(): int;
    public function stepLimit(): int;
}
```

Cache parsed programs inside the instance keyed by the source string (safe because IR is
immutable after parse). `steps()` is 0 before the first run.

## `Compiler` / `CompiledProgram`

```php
final class Compiler
{
    public function __construct(int $cells = 30000, int $stepLimit = 10_000_000) {}
    public function toPhp(string $code): string;      // source of: function (string $input): string
    public function compile(string $code): CompiledProgram;
    public function optimize(string $code): string;   // canonical BF with folds/clear loops
}

final class CompiledProgram
{
    public function __construct(string $phpSource, ?string $source = null) {}
    public function run(string $input = ''): string;
    public function phpSource(): string;
    public function source(): ?string;                // original BF, when known
}
```

The compiled closure must have exactly the generated PHP source as its body. It must
reproduce interpreter output byte-for-byte, throw `TapeException` on out-of-range pointers
and `StepLimitException` when loops run away. Use fully-qualified exception class names in
generated code. `eval()` is acceptable; generated code only contains text produced from
validated IR, never raw BF input. `optimize()` returns BF that preserves semantics and
removes comments. A compiled program is reusable across runs (fresh tape each run).

## `Builder`

A fluent emitter that also tracks the current cell value so consecutive `echo()` calls are
optimal. API:

```php
final class Builder
{
    public static function make(): self;
    public function raw(string $code): self;
    public function add(int $delta): self;
    public function move(int $offset): self;      // negative = left
    public function right(int $n = 1): self;
    public function left(int $n = 1): self;
    public function output(int $times = 1): self;
    public function input(int $times = 1): self;
    public function clear(): self;                // emits [-]
    public function echo(string $text): self;     // optimal +/- from current known value
    public function readValue(): self;            // emits ,[.,] : echo one NUL-terminated input value
    public function cat(): self;                  // emits ,[.,]
    public function loop(string $body): self;     // emits [ body ]
    public function code(): string;
    public function program(string $name = 'builder'): Program;
}
```

- `echo` assumes it may start from an unknown cell: if unknown, emit `[-]` first. Track
  known value through `add`, `echo`, `clear`, and `readValue` (which ends at 0). `move`,
  `right`, `left` keep the value. `input`, `loop`, and `raw` make it unknown unless the
  emitted text is trivially known.
- Emit the shortest of `+`/`-` runs for a delta and `>`/`<` for a move. `add(0)` and
  `move(0)` emit nothing. `output(0)` / `input(0)` emit nothing; negative counts throw
  `InvalidArgumentException`.
- Builder does not validate the tape or brackets; that is the runtime's job.

## `Template` ("Brainfuck Blade")

```php
final class Template
{
    public function __construct(?Machine $machine = null) {}
    public function compile(string $template): Program;
    public function render(string $template, array $data = []): string;
    public function compiledCount(): int;
}
```

- `{{ name }}` = HTML-escaped value; `{!! name !!}` = raw value. Keys may optionally be
  written `{{ $name }}`. Whitespace inside delimiters is allowed. `@{{ ... }}` renders the
  literal delimiter text without the `@`.
- Compile static chunks with `Builder::echo`; compile each placeholder as
  `Builder::readValue` (one NUL-terminated value from input).
- `render()` consumes values in **order of placeholder occurrence** (repeats consume a
  value each time). Build input with `implode("\0", $values)`; the last value needs no
  trailing NUL. Escaping happens before the value enters Brainfuck.
- Missing key, array/object value that is not `Stringable`, or a value containing `\0`
  throws `InvalidArgumentException`. HTML escaping uses
  `htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.
- Cache compiled programs by template string (and report the cache size). `render` must
  work with dynamic values without recompiling on every call.

## HTTP contract

```php
final class Request
{
    public static function create(string $method, string $uri, array $headers = [], string $body = ''): self;
    public static function fromGlobals(): self;
    public function method(): string;          // upper-case
    public function path(): string;            // raw path, leading slash, no query
    public function query(string $key, ?string $default = null): ?string;
    public function header(string $name, ?string $default = null): ?string;
    public function headers(): array;          // original names => values
    public function body(): string;
    public function isMethod(string $method): bool;
}

final class Response
{
    public function __construct(string $body = '', int $status = 200, array $headers = []);
    public static function text(string $body, int $status = 200, array $headers = []): self;
    public static function html(string $body, int $status = 200, array $headers = []): self;
    public static function json(mixed $data, int $status = 200, array $headers = []): self;
    public static function redirect(string $location, int $status = 302): self;
    public static function notFound(string $body = 'Not Found'): self;
    public static function noContent(): self;
    public function body(): string;
    public function status(): int;
    public function headers(): array;
    public function header(string $name): ?string;
    public function withHeader(string $name, string $value): self;
    public function withStatus(int $status): self;
    public function send(): void;
}

final class Route
{
    public function method(): string;
    public function uri(): string;
    public function handler(): mixed;
    public function middleware(array|string $middleware): self;
    public function middlewareList(): array;
    public function describeHandler(): string;
    public function matches(string $method, string $path): ?array; // params assoc or null
}

final class Router
{
    public function get(string $uri, mixed $handler): Route;
    public function post(string $uri, mixed $handler): Route;
    public function put(string $uri, mixed $handler): Route;
    public function patch(string $uri, mixed $handler): Route;
    public function delete(string $uri, mixed $handler): Route;
    public function any(string $uri, mixed $handler): Route;
    public function group(string $prefix, callable $routes, array $middleware = []): void;
    public function middleware(array|string $middleware): self; // global
    public function fallback(mixed $handler): void;
    public function dispatch(Request $request): Response;
    public function routes(): array;
}

final class Kernel
{
    public function __construct(Router $router, bool $debug = false) {}
    public function handle(Request $request): Response;
}
```

Behavior:

- Route URIs and request paths are normalised with a leading slash and no trailing slash
  (except `/`). `{name}` matches one non-empty segment and is `rawurldecode`d. Duplicate
  parameter names or malformed placeholders throw `InvalidArgumentException`.
- Handler kinds:
  - `Program` or BF source `string` (registered handler): run with the raw request body as
    input, return `Response::text(output)`.
  - callable: inject a `Request`-typed or `$request` parameter; inject other parameters by
    route-param name (cast to declared scalar type `int`, `float`, `bool`, `string` when
    possible); use declared defaults when no route value exists; otherwise throw
    `InvalidArgumentException`.
  - Return `Response` unchanged; `Program` runs with the request body; `string` becomes
    `Response::text`; `array` becomes `Response::json`; `int`/`float`/`bool`/`Stringable`
    become text. `null` becomes a 204.
- Method matching is case-insensitive. A path that matches another method yields 405 with
  an `Allow` header. Unknown path yields 404, or the fallback handler result. `HEAD`
  dispatches to `GET` (or a HEAD route) and the kernel strips the body.
- Middleware: global middleware wraps every dispatch, including 404/405. Route and group
  middleware are appended in declaration order. A middleware is either a closure
  `function (Request $request, Closure $next): Response` or an object with
  `handle(Request $request, Closure $next): Response`. Groups can nest; prefix and
  middleware stack correctly. Non-`Response` middleware returns are normalised like
  handler returns.
- `Kernel` catches `Throwable`: debug mode returns a text 500 with class and message;
  otherwise a generic "Internal Server Error". Do not leak stack traces.
- `Response` validates status 100–599 and rejects header names/values containing CR or LF.
  `json()` uses `JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`,
  and sets `Content-Type: application/json`.
- `Request::fromGlobals()` uses `$_SERVER`, `getallheaders()` when available (fallback to
  `HTTP_*` server keys), `$_GET`, and `php://input`.

## Tests

PHPUnit 11, no annotations; name methods `test*`. Cover at minimum:

- Parser: folding, comments, clear-loop detection (`[-]`, `[+]`, not `[--]`), pairing,
  unmatched brackets, empty input.
- Machine: Hello World, cat, cell wrapping, tape bounds, EOF=0, step limit, reuse.
- Compiler: byte-for-byte parity with Machine on canonical and generated programs,
  optimizer semantics, tape/step errors, reuse.
- Builder: echo deltas, unknown-state clearing, readValue/cat, moves, invalid counts.
- Template: static, escaped/raw, repeated/missing/empty values, NUL rejection, caching,
  dynamic render after a previous render.
- HTTP: routing, params/decoding, 404/405/Allow, HEAD, groups/middleware order, handler
  injection/coercion, Program/BF handlers, JSON, header validation, exception handling.

Definition of done for every module: `php -l` clean, tests written, no TODOs/stubs, public
API exactly as above, and a short handback listing files and commands run.

## Commands

From Windows, run PHP through WSL:

```powershell
wsl -e bash -lc "cd /mnt/c/dev/laravel-brainfuck && php -l src/Machine.php"
wsl -e bash -lc "cd /mnt/c/dev/laravel-brainfuck && vendor/bin/phpunit --do-not-cache-result --filter Machine"
```
