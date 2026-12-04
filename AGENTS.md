# AGENTS.md — Laravel Brainfuck

## What this is

A real full-stack Brainfuck framework: PHP host runtime, Brainfuck application
logic. The demo landing page is itself rendered by a compiled Brainfuck template.
Correctness is enforced by PHPUnit and PHPStan level 8.

## Commands

```bash
composer install
composer test
composer analyse
composer check
php artisan bf:serve
php artisan bf:route:list
php artisan bf:run programs/hello.bf
php artisan bf:compile programs/hello.bf --output=programs/hello.min.bf
php artisan migrate --seed
php artisan migrate:fresh --seed
php artisan db:seed
php artisan queue:work --stop-when-empty
php artisan queue:failed
php artisan workflow:list
php artisan schedule:list
php artisan about
```

On Windows, run PHP through WSL:

```powershell
wsl -e bash -lc "cd /mnt/c/dev/laravel-brainfuck && composer check"
```

## Conventions

- PHP 8.2+, `declare(strict_types=1)`, namespace `Laravel\Brainfuck\`.
- No production dependencies. PHPUnit and PHPStan are dev-only.
- Brainfuck semantics are binding and documented in `SPEC.md`.
- Templates compile to Brainfuck; do not add a PHP template shortcut.
- Route handlers that are `Program` or BF-source strings execute on the tape.
- Public APIs are covered by tests; a feature without a test is a rumour.
- Run `composer check` before handing back. Do not weaken tests to pass.
- The demo app must boot with `php -S` and answer real HTTP requests.

## Map

| Path | Responsibility |
|---|---|
| `src/Parser.php` | source → validated IR, folding, clear loops |
| `src/Machine.php` | interpreter |
| `src/Compiler.php` | IR → PHP source, optimizer |
| `src/Builder.php` | fluent Brainfuck emitter |
| `src/Template.php` | Brainfuck Blade |
| `src/Support/` | container, env, string helpers, facades |
| `src/Config/` | dot-notation configuration repository |
| `src/Foundation/` | application bootstrap, paths, container, config |
| `src/Database/` | connections, query builder, schema, migrations, models, relations, seeders |
| `src/Http/` | request, response, route, router, kernel |
| `src/Console/` | artisan-style CLI |
| `app/` | demo application and models |
| `config/` | application and database configuration |
| `database/` | migrations and seeders |
| `public/` | HTTP entrypoint |
| `programs/` | checked-in `.bf` programs |
| `tests/` | unit + feature suite |

## Definition of done

1. `php -l` clean on changed files.
2. Relevant tests pass; full `composer check` passes.
3. `php artisan bf:serve` boots and `curl /` returns the BF-rendered landing page.
4. No TODOs, stubs or claims that the code does not back up.
