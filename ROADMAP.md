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
| 2 | Sessions, cookies, CSRF, validation, authentication, authorization, password reset, email verification, social login | In progress |
| 3 | Cache, filesystem/storage, uploads, mail, notifications | Planned |
| 4 | Queues, failed jobs, durable workflows, scheduling | Planned |
| 5 | Events, listeners, broadcasting/SSE, Inertia-style page responses, pagination | Planned |
| 6 | Testing kit, generators, docs site, demo blog, CI, packaging | Planned |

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
- `Validator` with rules: required, string, email, min, max, confirmed, unique, exists, in, regex, numeric, boolean, date.
- `Auth` manager, session guard, user provider, `Authenticatable` contract.
- Register, login, logout, remember-me, password reset tokens, email verification.
- Gates and policies, `can` middleware, `@can`-style helpers.
- Social login drivers behind a contract (Google, GitHub, Microsoft) with a fake driver for tests.
- Brainfuck-rendered auth pages and a protected dashboard.

## Phase 3 — Cache, storage, mail

- Cache repository: array, file, database drivers; remember/forever/increment.
- Filesystem: local driver, uploads, MIME checks, public disk, signed URLs.
- Mail: log, file and SMTP transports; Mailable objects; Brainfuck-rendered mail views.
- Notifications: mail and database channels, queued notifications.

## Phase 4 — Queues, workflows, scheduling

- Database queue: push, reserve, release, delete, attempts, backoff, failed jobs table.
- `queue:work`, `queue:failed`, `queue:retry`, `queue:flush`.
- Jobs as PHP classes or Brainfuck programs with serialized payloads.
- Durable workflows: steps, checkpoints, sleeps, resume after restart, failure handling.
- Scheduler: cron expressions, `schedule:run`, `schedule:work`, overlap protection.

## Phase 5 — Events, real-time, pages

- Event dispatcher, listeners, subscribers, queued listeners.
- Broadcasting over Server-Sent Events with channel authorization; live page props.
- Inertia-style page responses: component + props JSON, optional server-rendered shell.
- Pagination with query-string preservation.
- Fragment rendering for partial updates.

## Phase 6 — DX, testing, docs, demo

- HTTP test client with assertions, database testing helpers, factories.
- Model/post factories and seeders.
- `make:*` generators for models, migrations, controllers, middleware, jobs, policies, tests.
- `about`, `route:list`, `db:show`, `tinker`-style Brainfuck REPL.
- Docs: installation, routing, views, database, auth, queues, workflows, broadcasting, testing.
- Demo blog: users, posts, comments, auth, policies, image upload, queued notification, scheduled digest, live comments.
- GitHub Actions: PHP 8.2/8.3, PHPUnit, PHPStan, smoke tests.
- Packagist-ready packaging.

## Definition of done per phase

1. No stubs, TODOs or fake drivers.
2. Every public API covered by tests.
3. `composer check` green.
4. `scripts/smoke.sh`, `scripts/serve-smoke.sh` green when HTTP changes.
5. README and landing page updated to match reality.
6. State handed off in `STATE.md` at phase boundaries.
