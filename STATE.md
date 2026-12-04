# STATE

**Current phase:** 6 — Developer experience, testing, docs and the demo
**Last gate:** Phase 5 done: 494 tests, 2696 assertions, PHPStan level 8 clean,
HTTP smoke (23 checks) and the phase 5 smoke (16 checks) green.

## Session constraint (owner, 2026-12-04)

Sessions and subagents on this project must run on a zero-cost model. The
pricing catalog lists `opencode-go/glm-5.4` and `opencode-go/minimax-m4` as
billed. The zero-cost model used so far is `opencode/deepseek-v4.1-flash-free`.

## Completed phases

| Phase | Scope | Result |
|---|---|---|
| 0 | HTTP, parser, interpreter, compiler, Blade, CLI, demo | Done, v0.1, 170 tests |
| 1 | Container, config, database, query builder, schema, migrations, models, relations, seeders | Done, v0.2, 240 tests |
| 2 | Sessions, cookies, CSRF, validation, hashing, auth, authorization | Done, v0.3, 301 tests |
| 3 | Cache, storage, uploads, mail, notifications, reset mail, verification, signed URLs, HTTP client, social login | Done, v0.4, 411 tests |
| 4 | Queues, failed jobs, queued notifications, durable workflows, scheduler | Done, v0.5, 471 tests |
| 5 | Events, queued listeners, SSE broadcasting, pages, fragments, pagination | Done, v0.6, 494 tests |

## Phase 5 delivered

| Slice | Files | State |
|---|---|---|
| Events | `src/Events/*`, `Event` facade, `event()` helper, `app/events.php` loading | Done |
| Broadcasting | `src/Broadcasting/*`, `config/broadcasting.php`, `Broadcast` facade, `broadcast()` helper | Done |
| Pages | `src/Page/Page.php`, `src/Page/Paginator.php`, `paginate()` on both builders | Done |
| Demo | `/live`, `POST /notes`, `/broadcast/{channel}`, `/notes-page`, `App\Events\NotePublished` | Done |
| Proof | `scripts/phase5-smoke.php` (16 checks) and new HTTP smoke assertions | Done |

## Decisions that bind the implementation

- Host infrastructure stays in PHP; Brainfuck remains the application and view
  language. Go and Rust runtimes also provide SQL, queues and crypto.
- Default database is SQLite; MySQL and PostgreSQL are configuration options.
- Migrations are anonymous classes returning `up()`/`down()`; the runner tracks
  batches. Models are active-record with casts, timestamps and relations.
- Sessions are file-backed and rotate their id on login and logout; remember-me
  tokens are SHA-256 hashes. Validation failures redirect back or return 422.
- Cache drivers are array, file and database; filesystem paths are traversal-safe;
  mail has array, log and SMTP transports; SMTP supports STARTTLS and AUTH LOGIN.
- Password reset and email verification tokens are SHA-256 hashes that expire
  once. Signed URLs are HMAC-SHA256 with optional expiry; failures are 403.
- The HTTP client uses PHP streams with TLS verification and retries connection
  failures and 5xx responses. Social login is OAuth 2.0 authorization-code with
  session state.
- Notifications resolve channels at runtime; queued notifications push
  `SendQueuedNotifications`, and `notifyNow()` bypasses the queue.

## Phase 4 design decisions (verified by probes, WSL PHP 8.3.6)

- **Job timeouts.** SIGALRM throws into the running job; a second alarm exits the
  process if the job swallows it. Without `pcntl`, an overrun is detected when
  the job returns.
- **Worker stop.** SIGTERM/SIGINT set a flag checked between jobs; handlers are
  restored when `work()` returns.
- **Job order.** UUIDv7 ids with 12 sequence bits make `ORDER BY id` first in,
  first out without an auto-increment column.
- **Overlap locks.** Advisory `flock()` files under `storage/framework/locks`,
  released by the OS when the holder exits. `Cache\Repository::add()` is not
  atomic and must not be used as a lock.
- **Workflows.** One `workflow_executions` row per run; each step checks
  `status = running` and `step = position`, checkpoints its output and dispatches
  the next position. Sleeps are a delayed job plus `available_at`, which is the
  source of truth. The completion hook is its own position. Duplicate jobs are
  no-ops.
- **Scheduler.** Five-field cron with lists, ranges, steps and names; the
  either-match rule applies when day-of-month and weekday are both restricted.
  Commands run in-process and their output is captured.
- **Test notes.** `queue:work` in the suite needs `--memory=0` (the PHPUnit
  process exceeds the 128 MB default and the worker would exit 12).
  `schedule:work` accepts `--max-cycles` and `--interval`.
- **Shell on Windows.** Run PHP through WSL and put loops and `$variables` in a
  script file; inline `wsl -e bash -lc` commands lose them.

## Phase 5 design decisions

- **Events.** Listeners resolve through the container. Wildcards match the event
  name (the FQCN for object events) and receive the name first. Queued listeners
  are pushed as `CallQueuedListener` jobs.
- **Broadcasting.** Append-only JSON lines per channel under
  `storage/framework/broadcast`; the line number is the message id. The SSE
  response is bounded and resumable through `Last-Event-ID`, so a single-threaded
  dev server never holds a worker forever. `private-`/`presence-` channels need
  a user and a parameterized pattern.
- **Pages.** JSON for `X-Inertia` or JSON clients; a shell with `data-page` for
  browsers; `X-Fragment` returns one Brainfuck-rendered fragment. Props can be
  limited by `only()`/`except()` and by partial-reload headers.
- **Pagination.** `paginate()` on both builders shares one `Paginator`; links
  keep the original query string and replace only `page`.

## Phase 6 plan

1. Testing kit: HTTP test client with assertions, database assertions, a base
   test case that boots a temporary application, and model factories.
2. Generators: `make:job`, `make:middleware`, `make:policy`, `make:test`,
   `make:factory`, `make:seeder` alongside the existing migration and model.
3. `db:show`, a Brainfuck REPL (`bf:repl`) and richer `route:list` output.
4. Docs: focused pages under `docs/` for installation, routing, views, database,
   auth, queues, workflows, broadcasting and testing.
5. Demo blog: comments with policies, an image upload, a queued notification, a
   scheduled digest and live comments on `/live`.
6. GitHub Actions for PHP 8.2 and 8.3, `composer check` and the smoke scripts;
   Packagist-ready metadata.

## Next actions

1. Build the testing kit and factories, then use them in the new tests.
2. Add the generators and the `db:show`, `bf:repl` commands.
3. Add the docs pages and the demo features.
4. Add CI, update the README, ROADMAP and STATE, run the full gate, commit.
