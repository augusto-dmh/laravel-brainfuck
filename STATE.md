# STATE

**Current phase:** 4 — Queues, workflows and scheduling
**Last gate:** Phase 3 done: 411 tests, 1979 assertions, PHPStan level 8 clean, HTTP/CLI/serve/auth/HTTP-client smoke green.

## Phase 1 work

| Slice | Files | State |
|---|---|---|
| Foundation | `src/Support/Container.php`, `src/Config/Repository.php`, `src/Support/Env.php`, `src/Foundation/Application.php`, `src/helpers.php`, facades | Done |
| Database core | `src/Database/Connection.php`, `DatabaseManager.php`, `QueryBuilder.php` | Done |
| Schema + migrations | `src/Database/Schema/*`, `src/Database/Migrations/Migrator.php` | Done |
| Models | `src/Database/Model.php`, `ModelQuery.php`, `Relations/*`, `Seeder.php` | Done |
| CLI / config / demo | `config/*.php`, `.env.example`, `src/Console/Application.php`, `app/Models`, `database/*`, routes | Done |

## Phase 2 work

| Slice | Files | State |
|---|---|---|
| Cookies + sessions | `src/Http/Cookie.php`, `CookieJar.php`, `src/Session/*`, `StartSession` | Done |
| CSRF | `src/Http/Middleware/VerifyCsrfToken.php`, `Store` token | Done |
| Validation | `src/Validation/Validator.php`, `ValidationException.php`, `Request::validate` | Done |
| Hashing | `src/Hashing/Hasher.php`, `config/hashing.php`, `Hash` facade | Done |
| Auth | `src/Auth/*`, `app/Models/User.php`, users migration, `UserSeeder`, `config/auth.php` | Done |
| Authorization | `src/Auth/Access/*`, `Auth`/`Gate` facades, `Authenticate`, `RedirectIfAuthenticated` | Done |
| Demo | login/register/dashboard/logout routes and Brainfuck templates | Done |

## Phase 3 work

| Slice | Files | State |
|---|---|---|
| Cache | `src/Cache/*`, `config/cache.php`, cache migration, `Cache` facade, `cache()` helper | Done |
| Filesystem | `src/Filesystem/*`, `config/filesystems.php`, `Storage` facade | Done |
| Uploads | `src/Http/UploadedFile.php`, `Request::file()`, `file`/`image`/`mimes` rules | Done |
| Mail | `src/Mail/*`, `config/mail.php`, `Mail` facade, MIME, SMTP/log/array transports | Done |
| Password reset | `src/Auth/Passwords/*`, reset/forgot routes, `ResetPassword` mailable | Done |
| Email verification | `src/Auth/Verification/*`, verification routes, `VerifyEmail` mailable | Done |
| Notifications | `src/Notifications/*`, `notifications` migration, `Notification` facade | Done |
| Signed URLs | `src/Http/UrlSigner.php`, `ValidateSignature`, `Request::fullUrl()` | Done |
| HTTP client | `src/Http/Client/*`, `config/http.php`, `Http` facade, `http()` helper | Done |
| Social login | `src/Auth/Social/*`, `config/services.php`, GitHub/Google drivers, demo routes | Done |

## Decisions

- Host infrastructure stays in PHP; Brainfuck remains the application/view language. This matches how Go/Rust runtimes provide SQL, queues and crypto.
- Default local database is SQLite; MySQL and PostgreSQL are configuration options with the same query builder.
- Migrations are anonymous-class PHP files returning `up()`/`down()`; the runner tracks batches.
- Models are active-record and use the default connection unless a `$connection` property names another.
- Config is loaded from `config/*.php`; `.env` supplies environment overrides.
- No PHPUnit database package; tests use in-memory or temp-file SQLite directly.
- Sessions use the file driver and rotate the id on login and logout; remember-me tokens are stored as SHA-256 hashes.
- Validation failures redirect back with flashed errors and old input for HTML, or return 422 JSON for API requests.
- Authorization failures render a 403 page or JSON 403.
- Cache drivers are array, file and database; file writes are atomic and
  increments take an advisory lock.
- Filesystem paths are always relative to their disk; absolute paths, NUL bytes,
  `..` segments and root deletes are rejected.
- Mail messages are immutable clones; the SMTP transport supports STARTTLS and
  AUTH LOGIN and dot-stuffs message bodies.
- Password reset and email verification tokens are stored as SHA-256 hashes,
  expire on a clock and are consumed once.
- Notifications resolve channels at runtime; mail recipients come from an
  explicit message, a route override or the notifiable's email attribute.
- Signed URLs are HMAC-SHA256 over the URL without the signature, with an
  optional expiry; tampering or expiry yields 403.
- The HTTP client uses PHP streams with TLS verification, no production
  dependency; retries cover connection failures and 5xx responses.
- Social login implements OAuth 2.0 authorization-code with session state;
  GitHub fetches a verified email when the profile hides it.

## Phase 3 plan

1. ~~Cache repository with array, file and database drivers; `remember`, `forever`, increment.~~
2. ~~Filesystem abstraction, local disk, uploads and MIME checks.~~
3. ~~Mail transports (log, file, SMTP), Mailable objects and Brainfuck-rendered mail views.~~
4. ~~Password reset and email verification on top of the mail layer.~~
5. ~~Signed URLs and signature validation middleware.~~
6. ~~Notifications over mail and database channels.~~
7. ~~Social login drivers behind a contract, with runtime custom providers for tests.~~
8. ~~HTTP client with JSON/form bodies, auth, retries and response helpers.~~
9. ~~Gate: full suite, PHPStan, smoke and commit.~~

## Phase 4 plan

1. Database queue with push, reserve, release, delete, attempts, backoff and a
   failed-jobs table.
2. `queue:work`, `queue:failed`, `queue:retry` and `queue:flush`.
3. Jobs as PHP classes and Brainfuck programs with serialized payloads.
4. Durable workflows: steps, checkpoints, sleeps, resume and failure handling.
5. Scheduler: cron expressions, `schedule:run`, `schedule:work`, overlap locks.

## Next actions

1. Build the queue contracts, database driver, worker and CLI commands.
2. Add job serialization, Brainfuck job handlers and tests.
3. Build durable workflows on top of the queue.
4. Add the scheduler and overlap protection.
5. Run `composer check`, all smoke tests and commit Phase 4.
