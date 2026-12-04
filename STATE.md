# STATE

**Current phase:** 3 — Cache, storage, mail, password reset and email verification
**Last gate:** Phase 3 core: 373 tests, 1755 assertions, PHPStan level 8 clean, HTTP/CLI/serve/auth smoke green.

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
| Notifications | Mail and database channels | Pending |
| Social login | OAuth contract and drivers | Pending |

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

## Phase 3 plan

1. ~~Cache repository with array, file and database drivers; `remember`, `forever`, increment.~~
2. ~~Filesystem abstraction, local disk, uploads and MIME checks.~~
3. ~~Mail transports (log, file, SMTP), Mailable objects and Brainfuck-rendered mail views.~~
4. ~~Password reset and email verification on top of the mail layer.~~
5. Signed URLs and signature validation middleware.
6. Notifications over mail and database channels.
7. Social login drivers behind a contract, with a fake driver for tests.
8. Gate: full suite, PHPStan, smoke and commit.

## Next actions

1. Build signed URLs and the signature middleware.
2. Build notifications: contract, mail/database channels, migration and tests.
3. Build the HTTP client and social login contract, drivers and fake driver.
4. Run `composer check`, all smoke tests and commit Phase 3.
