# Installation

## Requirements

- PHP 8.2 or newer with PDO SQLite (bundled with PHP)
- Composer 2
- A writable `storage/` directory
- Optional: `pcntl` for hard job timeouts and graceful worker shutdown
- Optional: MySQL or PostgreSQL; SQLite is the default and needs no server

No application services, brokers or daemons are required. The queue, cache,
sessions, mail log, broadcasts and scheduler all run on files or the database.

## Install the demo application

```bash
composer install
cp .env.example .env
php artisan migrate --seed
php artisan bf:serve
```

Open <http://127.0.0.1:8000>. The landing page is rendered by a compiled
Brainfuck template, not by PHP HTML.

Useful first stops:

| URL | What it proves |
|---|---|
| `/` | A Brainfuck-rendered landing page |
| `/blog` | SQLite rows read through models and rendered by Brainfuck |
| `/blog/1` | Comments, auth-aware forms and image uploads |
| `/login` | Sessions, CSRF and password hashing |
| `/dashboard` | A protected route behind middleware |
| `/live` | Server-Sent Events over an append-only channel log |
| `/notes-page` | Inertia-style page responses, fragments and pagination |

The seeded account is `demo@example.com` with the password `password`.

## Commands you will use

```bash
php artisan about                 # environment, database and table count
php artisan route:list            # methods, URIs, handlers, middleware counts
php artisan db:show               # tables and row counts
php artisan migrate               # run pending migrations
php artisan migrate:fresh --seed  # rebuild the demo database
php artisan db:seed               # run the seeders again
php artisan queue:work --stop-when-empty
php artisan schedule:list
php artisan blog:digest           # mail a digest of the last week of posts
composer check                    # PHPUnit + PHPStan level 8
```

## Environment

`.env.example` documents every variable. The ones that change behaviour most:

| Variable | Default | Purpose |
|---|---|---|
| `APP_ENV` | `production` | `local` and `testing` enable debug-friendly defaults |
| `APP_DEBUG` | `false` | Render exception messages in responses |
| `APP_URL` | `http://localhost` | Absolute URLs for mail, signed URLs and pages |
| `APP_KEY` | empty | HMAC key for signed URLs |
| `DB_CONNECTION` | `sqlite` | `sqlite`, `mysql` or `pgsql` |
| `DB_DATABASE` | `database/database.sqlite` | SQLite file or database name |
| `SESSION_DRIVER` | `file` | File-backed sessions |
| `CACHE_DRIVER` | `file` | `array`, `file` or `database` |
| `QUEUE_CONNECTION` | `sync` | `sync` or `database` |
| `MAIL_MAILER` | `log` | `log`, `array` or `smtp` |
| `MAIL_DIGEST_ADDRESS` | `demo@example.com` | Recipient of `blog:digest` |
| `FILESYSTEM_DISK` | `local` | Default disk; uploads use `public` |

Set `APP_KEY` to a long random string before using signed URLs. It is not
needed for sessions or CSRF tokens, which have their own secrets.

## Directory layout

```
app/                 demo application: routes, models, policies, notifications,
                     events, commands, scheduler, views
config/              configuration files (dot notation, .env overrides)
database/            migrations, seeders, the SQLite file
docs/                these guides
programs/            checked-in .bf programs, including Hello World and cat
public/              HTTP document root; public/storage holds uploaded files
scripts/             end-to-end smoke scripts
src/                 the framework
storage/             logs, sessions, cache, broadcasts, locks
tests/               PHPUnit unit and feature tests
artisan              the CLI entrypoint
```

## Production

`bf:serve` wraps PHP's built-in server and is for development. In production,
point PHP-FPM (or another SAPI) at `public/index.php` and give the web user
write access to `storage/`. Then:

```cron
* * * * * cd /srv/app && php artisan schedule:run >> /dev/null 2>&1
```

Run one or more `php artisan queue:work` processes when
`QUEUE_CONNECTION=database`; the scheduler itself drains one job per minute in
the demo so a fresh checkout needs no extra process. Keep `storage/` on a
shared volume if several web nodes must see the same sessions, broadcasts and
locks, or move those drivers to the database.

Next: [routing](routing.md).
