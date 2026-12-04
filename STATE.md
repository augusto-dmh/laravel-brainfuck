# STATE

**Current phase:** 2 — Auth and security
**Last gate:** Phase 1 done: 240 tests, 1167 assertions, PHPStan level 8 clean, HTTP/CLI/serve smoke green.

## Phase 1 work

| Slice | Files | State |
|---|---|---|
| Foundation | `src/Support/Container.php`, `src/Config/Repository.php`, `src/Support/Env.php`, `src/Foundation/Application.php`, `src/helpers.php`, facades | Done |
| Database core | `src/Database/Connection.php`, `DatabaseManager.php`, `QueryBuilder.php` | Done |
| Schema + migrations | `src/Database/Schema/*`, `src/Database/Migrations/Migrator.php` | Done |
| Models | `src/Database/Model.php`, `ModelQuery.php`, `Relations/*`, `Seeder.php` | Done |
| CLI / config / demo | `config/*.php`, `.env.example`, `src/Console/Application.php`, `app/Models`, `database/*`, routes | Done |

## Decisions

- Host infrastructure stays in PHP; Brainfuck remains the application/view language. This matches how Go/Rust runtimes provide SQL, queues and crypto.
- Default local database is SQLite; MySQL and PostgreSQL are configuration options with the same query builder.
- Migrations are anonymous-class PHP files returning `up()`/`down()`; the runner tracks batches.
- Models are active-record and use the default connection unless a `$connection` property names another.
- Config is loaded from `config/*.php`; `.env` supplies environment overrides.
- No PHPUnit database package; tests use in-memory or temp-file SQLite directly.

## Phase 2 plan

1. Session store (file driver), cookie jar, CSRF tokens and middleware.
2. Validator with required/string/email/min/max/confirmed/unique/exists/in/regex/numeric/boolean/date rules.
3. Session guard, user provider, registration, login, logout, remember-me.
4. Password reset tokens, email verification, gates and policies.
5. Brainfuck-rendered auth pages and a protected dashboard.
6. Gate: full suite, PHPStan, smoke and commit.

## Next actions

1. Build sessions and cookies with tests.
2. Add validation and CSRF middleware.
3. Add authentication, authorization and the demo dashboard.
4. Run `composer check`, smoke tests and commit Phase 2.
