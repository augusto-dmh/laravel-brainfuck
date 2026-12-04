# STATE

**Current phase:** 6 — Developer experience, testing, docs and the demo (**complete**)
**Release:** `v1.0.0`
**Last gate:** 517 tests, 2938 assertions, PHPStan level 8 clean, all seven smoke
scripts green.

## Session constraint (owner)

Sessions and subagents must run on a zero-cost model. The catalog lists
`opencode-go/glm-5.4`, `opencode-go/minimax-m4` and
`opencode-go/deepseek-v4.1-flash` as billed. Used for this phase:
`opencode/deepseek-v4.1-flash-free` is the required model; if a thread starts on
a billed model it must be switched back before doing work.

## Completed

| Phase | Scope | Result |
|---|---|---|
| 0 | HTTP, parser, interpreter, compiler, Blade, CLI, demo | v0.1, 170 tests |
| 1 | Container, config, database, migrations, models, relations | v0.2, 240 tests |
| 2 | Sessions, CSRF, validation, auth, authorization | v0.3, 301 tests |
| 3 | Cache, storage, mail, notifications, reset/verification, signed URLs, HTTP client, social login | v0.4, 411 tests |
| 4 | Queues, failed jobs, queued notifications, workflows, scheduler | v0.5, 471 tests |
| 5 | Events, queued listeners, SSE broadcasting, pages, fragments, pagination | v0.6, 494 tests |
| 6 | Testing kit, factories, generators, demo blog, docs, CI, packaging | v1.0, 517 tests |

## Phase 6 delivered

- `src/Testing/TestCase.php` boots a throwaway app (SQLite, array cache, sync
  queue), supports `defineConfig()`, `routes()`, `migrate()`, all verbs,
  `postJson()`, `postFiles()`, `actingAs()`, `csrfToken()` and database
  assertions; session cookies persist between requests.
- `src/Testing/TestResponse.php` asserts status, body, headers, redirects and
  JSON paths.
- `src/Database/Factory.php` with `new()`, `count()`, `state()`, `make()`,
  `create()` and `createMany()`, plus `UserFactory`, `PostFactory` and
  `CommentFactory` in `database/factories`.
- Generators: `make:controller`, `make:middleware`, `make:job`, `make:policy`,
  `make:test`, `make:factory`, `make:seeder`; they refuse to overwrite and every
  generated file is syntax-checked by the suite.
- `db:show` (tables and row counts), `bf:repl` (line-based, testable through
  `Console\Repl` with streams), and `app/commands.php` for application commands.
- Demo blog: `POST /blog/{id}/comments` behind auth and CSRF with validation,
  `CommentPolicy` and `DELETE /comments/{id}`, a validated image upload through
  the public disk (`POST /blog/{id}/image`), and a queued `CommentPosted`
  notification (mail + database) to the post author.
- `blog:digest` mails the last week of posts; it is registered daily in
  `app/schedule.php` with an overlap lock.
- Multipart requests carry `$_POST` form fields into the request body, so the
  CSRF token survives a real browser upload. Validation and authorization
  exceptions render inside the middleware pipeline, so flashed errors reach the
  next request.
- Docs under `docs/` (installation, routing, views, database, auth, queues,
  workflows, broadcasting, testing) with `docs/README.md` as the index; the
  root README follows the Laravel Go/Laravel Rust layout.
- `.github/workflows/ci.yml`: PHP 8.2 and 8.3, `composer check` and the smoke
  scripts. Composer metadata is complete for Packagist.

## Next release candidates

Nothing is required for `v1.0`. Natural follow-ups, if the project continues:

1. A `key:generate` command and an encrypted session cookie driver.
2. A docs build (static site) and a hosted demo.
3. PostgreSQL/MySQL CI matrix for the full suite, not only SQLite.
4. More social providers, plus an OAuth state store backed by the cache.

## Operational notes

- Run PHP through WSL: `wsl -e bash -lc 'bash <script>'`. Inline loops and
  `$variables` are mangled by the PowerShell hop; write a script file instead.
  Write commit messages to a file and use `git commit -F`.
- `queue:work` inside PHPUnit needs `--memory=0`; the test process exceeds the
  128 MB default and the worker then exits 12.
- `schedule:work` accepts `--max-cycles` and `--interval` for tests.
- Overlap locks are `flock()` files under `storage/framework/locks`; job ids are
  UUIDv7 with 12 sequence bits so `ORDER BY id` is FIFO.
- `composer check` takes about a minute (PHPUnit ~20 s, PHPStan ~60 s).
- Uploaded images live under `public/storage`, which is gitignored except for
  `.gitkeep`; the `public` disk serves them at `/storage/...`.
- `scripts/auth-smoke.sh` mutates the demo database (adds smoke users, comments
  and a cover image). Run `php artisan migrate:fresh --seed` before a clean
  demo or before the full smoke sweep.

## Phase 4/5 decisions worth keeping

- Timeouts: SIGALRM throws into the job; a second alarm exits if the job
  swallows it. Without `pcntl`, overruns are detected after the job returns.
- Workflows: one `workflow_executions` row per run; each step CAS-checks
  `status = running` and `step = position`, checkpoints its output and dispatches
  the next position. Sleeps are delayed jobs plus `available_at`.
- Broadcasting: append-only JSON lines per channel; bounded SSE responses resume
  with `Last-Event-ID`; `private-`/`presence-` channels need a user and a
  parameterized pattern.
- Pages: Inertia JSON or a shell with `data-page`; `X-Fragment` returns one
  Brainfuck-rendered fragment; pagination keeps the query string.
