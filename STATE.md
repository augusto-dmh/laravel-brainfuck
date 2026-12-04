# STATE

**Current phase:** 3 — Cache, storage and mail
**Last gate:** Phase 2 done: 301 tests, 1398 assertions, PHPStan level 8 clean, HTTP/CLI/serve/auth smoke green.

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
- Password reset email, email verification and social login are deferred to Phase 3, where mail and HTTP clients exist.

## Phase 3 plan

1. Cache repository with array, file and database drivers; `remember`, `forever`, increment.
2. Filesystem abstraction, local disk, uploads, MIME checks and signed URLs.
3. Mail transports (log, file, SMTP), Mailable objects and Brainfuck-rendered mail views.
4. Password reset and email verification on top of the mail layer.
5. Notifications over mail and database channels.
6. Gate: full suite, PHPStan, smoke and commit.

## Next actions

1. Build cache contracts, array/file/database stores and tests.
2. Add filesystem/storage and upload handling.
3. Add mail transports and Mailables.
4. Add password reset and email verification.
5. Run `composer check`, smoke tests and commit Phase 3.
