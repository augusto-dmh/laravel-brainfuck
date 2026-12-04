# Laravel Brainfuck — roadmap to full parity

This is the plan for turning the v0.1 HTTP framework into a full-stack framework
with the feature set of Laravel Go, Laravel Rust and Laravel itself.

**Architecture principle.** PHP is the runtime. Brainfuck is the application
language for views and programmable routes. Infrastructure that cannot sensibly
be written in eight instructions — SQL, password hashing, queues, HTTP clients —
is provided by the host, the same way Go and Rust runtimes provide it. Brainfuck
templates consume prepared data and Brainfuck programs remain first-class route
handlers and jobs.

## Status

| Phase | Scope | State |
|---|---|---|
| 0 | HTTP framework, parser, interpreter, compiler, Blade, CLI, demo | **Done** (`v0.1`, 170 tests) |
| 1 | Container, config, env, facades, database, query builder, schema, migrations, models, relations, seeders | **Done** (`v0.2`, 240 tests) |
| 2 | Sessions, cookies, CSRF, validation, authentication, authorization | **Done** (`v0.3`, 301 tests) |
| 3 | Cache, filesystem/storage, uploads, mail, notifications, password reset email, email verification, signed URLs, HTTP client, social login | **Done** (`v0.4`, 411 tests) |
| 4 | Queues, failed jobs, durable workflows, scheduling | **Done** (`v0.5`, 471 tests) |
| 5 | Events, listeners, broadcasting/SSE, Inertia-style page responses, pagination | **Done** (`v0.6`, 494 tests) |
| 6 | Testing kit, generators, docs, demo blog, CI, packaging | **Done** (`v1.0`, 517 tests) |

## Phase 1 — Foundation and data

**Foundation**

- `Support\Container` — bindings, singletons, instances, constructor autowiring, method injection.
- `Config\Repository` — dot-notation config, directory loading.
- `Support\Env` — `.env` parsing and typed access.
- `Foundation\Application` — base path, config, database, facades, bootstrapping.
- `Support\Facades\DB`, `Config`, `App` — Laravel-style static access.
- Global helpers: `app()`, `config()`, `env()`, `db()`, `base_path()`, `database_path()`, `storage_path()`.

**Data**

- `Database\Connection` — PDO for SQLite, MySQL, PostgreSQL; bindings, transactions, identifier quoting.
- `Database\DatabaseManager` — named connections, default connection, schema access.
- `Database\QueryBuilder` — select, where/orWhere, whereIn, whereNull, orderBy, limit/offset, insert, update, delete, count, exists.
- `Database\Schema\Builder` + `Blueprint` + `Column` — create/drop tables, columns, indexes, timestamps.
- `Database\Migrations\Migrator` — migrate, rollback, status, fresh, migration repository.
- `Database\Model` + `ModelQuery` + `Relations\HasMany` / `BelongsTo` — active-record models, casts, timestamps, mass assignment, relationships.
- `Database\Seeder` — seed runner.
- CLI: `migrate`, `migrate:rollback`, `migrate:status`, `migrate:fresh`, `db:seed`, `make:migration`, `make:model`, `about`.
- Config: `config/app.php`, `config/database.php`, `.env.example`.
- Demo: SQLite-backed posts table, model, BF-rendered list and detail pages.

**Gate**

- Full suite green, PHPStan level 8 clean, migrations run against SQLite, a seeded post is visible through a BF-rendered HTTP response, `bf:serve` still works.

**Delivered**

- Container, configuration, environment loading, application bootstrap and facades.
- PDO connections for SQLite/MySQL/PostgreSQL, query builder, schema builder, migrator, models, casts, timestamps, relations and seeders.
- CLI: `migrate`, `migrate:rollback`, `migrate:status`, `migrate:fresh`, `db:seed`, `make:migration`, `make:model`, `about`.
- Demo blog at `/blog` and `/blog/{id}` backed by SQLite and rendered by Brainfuck templates.
- Gate result: `240 tests, 1167 assertions`, PHPStan level 8 clean, HTTP/CLI/serve smoke green.

## Phase 2 — Auth and security

- Session store (file driver), cookie jar, CSRF tokens and middleware.
- `Validator` with rules: required, string, email, min, max, confirmed, unique, exists, in, regex, numeric, boolean, date, and the rest of the shipped rule set.
- `Auth` manager, session guard, user provider, `Authenticatable` contract.
- Register, login, logout and remember-me.
- Gates and policies, authorization exceptions rendered as 403 or JSON.
- Brainfuck-rendered auth pages and a protected dashboard.
- CSRF-protected login, registration, logout and dashboard flows, verified end to end over HTTP.

**Deferred:** password reset email and email verification need the mail
transports built in Phase 3; social login needs the HTTP client and OAuth
drivers, and moves with it. The token and guard foundations below already
support both.

**Delivered**

- File-backed sessions with flash data, old input, errors, CSRF tokens, expiry,
  garbage collection and id rotation.
- Cookie value objects and a cookie jar that preserves multiple `Set-Cookie`
  headers.
- `Validation\Validator` with 30 rules, custom messages, `unique`/`exists`
  through the query builder, and `ValidationException` rendered as a redirect
  with flashed errors or a 422 JSON body.
- `Hashing\Hasher` for bcrypt and argon2id, wired through `config/hashing.php`.
- `EloquentUserProvider` and `SessionGuard` with credential rehashing and
  hashed remember-me tokens.
- `Gate` with closure abilities, policies, `before`, `any`/`none` and
  `AuthorizationException`; `Authenticate` and `RedirectIfAuthenticated`
  middleware.
- `User` model, users migration, `UserSeeder`, login/register/dashboard/logout
  routes and Brainfuck-rendered pages.
- Gate result: `301 tests, 1398 assertions`, PHPStan level 8 clean, HTTP, CLI,
  serve and auth smoke green.

## Phase 3 — Cache, storage, mail

- Cache repository: array, file and database drivers; remember, forever,
  increment, pull and prefixed repositories.
- Filesystem: local disks, path-traversal protection, uploads, MIME checks and
  signed URLs with expiry.
- Mail: log, array and real SMTP transports; Mailable objects; MIME rendering.
- Password reset tokens and email verification built on the mail transports.
- Notifications: mail and database channels, `Notifiable` models and read state.
- Social login drivers for GitHub and Google behind an OAuth provider contract;
  custom providers can be registered at runtime.
- HTTP client with all verbs, JSON/form bodies, auth, timeouts, redirects,
  retries, and response helpers.

**Delivered.** The gate is green: 411 tests, PHPStan level 8 clean, and the
HTTP, CLI, serve, auth and HTTP-client smoke tests pass. Queued notifications
are intentionally deferred to Phase 4, where the queue exists.

## Phase 4 — Queues, workflows, scheduling

- Database queue: push, reserve, release, delete, attempts, backoff, failed jobs table.
- `queue:work`, `queue:failed`, `queue:retry`, `queue:flush`.
- Jobs as PHP classes or Brainfuck programs with serialized payloads.
- Durable workflows: steps, checkpoints, sleeps, resume after restart, failure handling.
- Scheduler: cron expressions, `schedule:run`, `schedule:work`, overlap protection.

**Delivered.** `v0.5`. Database and sync queues with UUIDv7 ordering, an atomic
reservation, retries with backoff, a failed-jobs table, timeouts through `pcntl`
with an elapsed-time fallback, graceful SIGTERM/SIGINT shutdown, memory-limited
restarts and a cooperative `queue:restart` signal. Queued notifications with
delay, queue name, tries and timeout. Durable workflows with ordered steps,
Brainfuck steps, sleeps, checkpoints, completion and failure hooks, resume and
cancel. A five-field cron parser and a scheduler with callback, command, job and
shell events, filters, environments, timezones and `flock()` overlap protection.
Gate result: `471 tests, 2540 assertions`, PHPStan level 8 clean, and the queue
smoke script proves migrations, queue, workflow and scheduler end to end.

## Phase 5 — Events, real-time, pages

- Event dispatcher, listeners, subscribers, queued listeners.
- Broadcasting over Server-Sent Events with channel authorization; live page props.
- Inertia-style page responses: component + props JSON, optional server-rendered shell.
- Pagination with query-string preservation.
- Fragment rendering for partial updates.

**Delivered.** `v0.6`. `EventDispatcher` with closures, listener classes with
`handle()` or `__invoke()`, wildcard patterns, subscribers, `until()`, `forget()`
and `app/events.php` registration. Queued listeners run as `CallQueuedListener`
jobs. Broadcasting publishes `ShouldBroadcast` events to append-only channel logs
under `storage/framework/broadcast`, streams them as SSE with `Last-Event-ID`
resume, and authorizes `private-`/`presence-` channels through parameterized
patterns. `Page` returns Inertia-style JSON or a rendered shell and supports
fragments requested with `X-Fragment`; `Paginator` works over both query builders
and models and keeps the query string in its links. The demo gained `/live` with
a real form, `/broadcast/{channel}` and `/notes-page`. Gate result:
`494 tests, 2696 assertions`, PHPStan level 8 clean, and the HTTP and phase 5
smoke scripts green.

## Phase 6 — DX, testing, docs, demo

- HTTP test client with assertions, database testing helpers, factories.
- Model/post factories and seeders.
- `make:*` generators for models, migrations, controllers, middleware, jobs, policies, tests.
- `about`, `route:list`, `db:show`, `tinker`-style Brainfuck REPL.
- Docs: installation, routing, views, database, auth, queues, workflows, broadcasting, testing.
- Demo blog: users, posts, comments, auth, policies, image upload, queued notification, scheduled digest, live comments.
- GitHub Actions: PHP 8.2/8.3, PHPUnit, PHPStan, smoke tests.
- Packagist-ready packaging.

**Delivered.** `v1.0`. `Testing\TestCase` and `TestResponse` boot a throwaway
application, dispatch every verb, assert bodies/status/headers/redirects/JSON,
run the real migrations and query the database; `actingAs()`, `csrfToken()` and
`postFiles()` cover authenticated and multipart flows, and session cookies
survive between requests. `Database\Factory` plus `UserFactory`,
`PostFactory` and `CommentFactory` build models. Generators cover
`make:controller`, `make:middleware`, `make:job`, `make:policy`, `make:test`,
`make:factory` and `make:seeder`, next to `make:migration` and `make:model`.
`db:show` and `bf:repl` round out the CLI.

The demo blog is real: comments are posted behind auth and CSRF with
validation, owned comments can be deleted through `CommentPolicy`, a queued
`CommentPosted` notification reaches the author on the mail and database
channels, posts accept a validated image upload through the public disk, and
`blog:digest` mails the last week of posts from `app/schedule.php` daily.
Application commands are registered in `app/commands.php`, an extension point
the console kernel dispatches after its built-ins.

The documentation lives in `docs/` (installation, routing, views, database,
auth, queues, workflows, broadcasting, testing) and `README.md` follows the
Laravel Go and Laravel Rust layout. Composer metadata is complete for
Packagist, and CI runs PHP 8.2/8.3, `composer check` and the smoke scripts.

Gate result: `517 tests, 2938 assertions`, PHPStan level 8 clean, and all seven
smoke scripts green (`smoke`, `auth-smoke`, `cli-smoke`, `serve-smoke`,
`http-client-smoke`, `queue-smoke`, `phase5-smoke`).

## Definition of done per phase

1. No stubs, TODOs or fake drivers.
2. Every public API covered by tests.
3. `composer check` green.
4. `scripts/smoke.sh`, `scripts/serve-smoke.sh` green when HTTP changes.
5. README and landing page updated to match reality.
6. State handed off in `STATE.md` at phase boundaries.
