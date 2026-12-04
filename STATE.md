# STATE

**Current phase:** 6 — Developer experience, testing, docs and the demo (in progress)
**Last gate:** 498 tests, 2790 assertions, PHPStan level 8 clean, phase 4 and
phase 5 smoke scripts green.

## Session constraint (owner)

Sessions and subagents must run on a zero-cost model. The catalog lists
`opencode-go/glm-5.4` and `opencode-go/minimax-m4` as billed. Used:
`opencode/deepseek-v4.1-flash-free`.

## Completed

| Phase | Scope | Result |
|---|---|---|
| 0 | HTTP, parser, interpreter, compiler, Blade, CLI, demo | v0.1, 170 tests |
| 1 | Container, config, database, migrations, models, relations | v0.2, 240 tests |
| 2 | Sessions, CSRF, validation, auth, authorization | v0.3, 301 tests |
| 3 | Cache, storage, mail, notifications, reset/verification, signed URLs, HTTP client, social login | v0.4, 411 tests |
| 4 | Queues, failed jobs, queued notifications, workflows, scheduler | v0.5, 471 tests |
| 5 | Events, queued listeners, SSE broadcasting, pages, fragments, pagination | v0.6, 494 tests |
| 6 (part) | Testing kit, factories, generators, `db:show`, `bf:repl`, CI | 498 tests |

## Phase 6 delivered so far

- `src/Testing/TestCase.php` boots a throwaway app (SQLite, array cache, sync
  queue), supports `defineConfig()`, `routes()`, `migrate()`, all verbs,
  `postJson()` and database assertions.
- `src/Testing/TestResponse.php` asserts status, body, headers, redirects and
  JSON paths.
- `src/Database/Factory.php` with `new()`, `count()`, `state()`, `make()`,
  `create()` and `createMany()`.
- Generators: `make:controller`, `make:middleware`, `make:job`, `make:policy`,
  `make:test`, `make:factory`, `make:seeder`; they refuse to overwrite and every
  generated file is syntax-checked by the suite.
- `db:show` (tables and row counts), `bf:repl` (line-based, testable through
  `Console\Repl` with streams).
- `.github/workflows/ci.yml`: PHP 8.2 and 8.3, `composer check` and the smoke
  scripts.
- README sections for the testing kit, factories and generators.

## Phase 6 remaining (next actions)

1. Demo blog: `POST /blog/{id}/comments` behind auth and CSRF with a
   `CommentPolicy`, an image upload for posts, a queued comment notification to
   the post author and a `blog:digest` command scheduled in `app/schedule.php`.
2. Docs: focused pages under `docs/` (installation, routing, views, database,
   auth, queues, workflows, broadcasting, testing) and a docs index.
3. Packaging: a final pass over `composer.json` metadata and a README badge.
4. Run the full gate and all smoke scripts, then commit and tag `v1.0`.

## Operational notes

- Run PHP through WSL: `wsl -e bash -lc 'bash <script>'`. Inline loops and
  `$variables` are mangled by the PowerShell hop; write a script file instead.
  Write commit messages to a file and use `git commit -F`.
- `queue:work` inside PHPUnit needs `--memory=0`; the test process exceeds the
  128 MB default and the worker then exits 12.
- `schedule:work` accepts `--max-cycles` and `--interval` for tests.
- Overlap locks are `flock()` files under `storage/framework/locks`; job ids are
  UUIDv7 with 12 sequence bits so `ORDER BY id` is FIFO.
- `composer check` takes about a minute (PHPUnit ~30 s, PHPStan ~60 s).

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
