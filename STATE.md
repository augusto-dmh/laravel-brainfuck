# STATE

**Current phase:** 5 — Events, broadcasting and pages
**Last gate:** Phase 4 done: 471 tests, 2540 assertions, PHPStan level 8 clean,
and the HTTP, auth, CLI, serve, HTTP-client and queue smoke scripts green.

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

## Phase 4 delivered

| Slice | Files | State |
|---|---|---|
| Queue core | `src/Queue/*`, `config/queue.php`, jobs migration, `Queue` facade, `queue()`/`dispatch()` | Done |
| Worker | timeouts, stop signals, memory limit, restart signal, failure hook, reporter | Done |
| CLI | `queue:work`, `queue:failed`, `queue:retry`, `queue:flush`, `queue:clear`, `queue:restart` | Done |
| Queued notifications | `ShouldQueue`, `Queueable`, `SendQueuedNotifications`, `notifyNow()` | Done |
| Workflows | `src/Workflow/*`, `workflow_executions` migration, four CLI commands | Done |
| Scheduler | `src/Schedule/*`, `src/Support/FileLock.php`, `config/schedule.php`, `app/schedule.php`, four CLI commands | Done |
| Proof | `scripts/queue-smoke.php`: real migrations, queue, worker, workflow and scheduler, 18 checks | Done |

## Decisions that bind the implementation

- Host infrastructure stays in PHP; Brainfuck remains the application and view
  language. Go and Rust runtimes also provide SQL, queues and crypto.
- Default database is SQLite; MySQL and PostgreSQL are configuration options.
- Migrations are anonymous classes returning `up()`/`down()`; the runner tracks
  batches.
- Models are active-record with casts, timestamps, mass assignment and relations.
- Sessions are file-backed and rotate their id on login and logout; remember-me
  tokens are stored as SHA-256 hashes.
- Validation failures redirect back with flashed errors, or return 422 JSON.
- Cache drivers are array, file and database; filesystem paths are relative and
  traversal-safe; mail has array, log and SMTP transports; SMTP supports
  STARTTLS and AUTH LOGIN.
- Password reset and email verification tokens are SHA-256 hashes, expire and
  are consumed once.
- Notifications resolve channels at runtime; queued notifications push
  `SendQueuedNotifications` and `notifyNow()` bypasses the queue.
- Signed URLs use HMAC-SHA256 with optional expiry; failures are 403.
- The HTTP client uses PHP streams, verifies TLS and retries connection failures
  and 5xx responses.
- Social login is OAuth 2.0 authorization-code with session state; GitHub
  fetches a verified email when the profile hides it.

## Phase 4 design decisions (probes run on 2026-12-04, WSL PHP 8.3.6)

- **Job timeouts.** A SIGALRM handler that throws into the running job
  interrupted `sleep()` and a busy loop at exactly the timeout. The handler
  re-arms a second alarm that exits the process if the job swallows the
  exception (probe: exit 9). Without `pcntl`, an overrun is detected when the
  job returns and handled as a failed attempt.
- **Worker stop.** SIGTERM and SIGINT set a stop flag checked between jobs;
  `sleep()` returns early on a signal. Handlers are restored when `work()`
  returns.
- **Job order.** `jobs.id` is a UUIDv7 with 12 sequence bits, so `ORDER BY id` is
  first in, first out without an auto-increment column on any driver.
- **Overlap locks.** Advisory `flock()` files under `storage/framework/locks`;
  exclusive across processes on ext4 and on the project's drvfs storage, and
  released when the holder exits. `Cache\Repository::add()` is check-then-write
  and must not be used as a lock.
- **Workflows.** One `workflow_executions` row per run. Each step job checks
  `status = running` and `step = position`, checkpoints its output, then
  dispatches the next position; sleeps become a delayed job plus an
  `available_at` on the run, which is the source of truth. The completion hook
  is its own position. `failed()` marks the run failed and calls the failure
  hook. Duplicate jobs are no-ops.
- **Scheduler.** Five-field cron with lists, ranges, steps and names; the
  either-match rule applies when day-of-month and weekday are both restricted.
  Command events run in-process through the console application and their output
  is captured. `withoutOverlapping()` and `onOneServer()` share one lock.
- **Test notes.** `queue:work` in the suite needs `--memory=0`, because the
  PHPUnit process itself exceeds the 128 MB default and the worker then exits
  with code 12. `schedule:work` accepts `--max-cycles` and `--interval` so the
  loop is testable without waiting a minute.
- **Shell on Windows.** Run PHP through WSL. Put loops and `$variables` in a
  script file; inline `wsl -e bash -lc` commands lose them.

## Phase 5 plan

1. Event dispatcher: listeners, wildcards, subscribers, queued listeners on the
   existing queue, `Event` facade and `event()` helper.
2. Broadcasting over Server-Sent Events with channel authorization, backed by
   append-only channel logs under `storage/framework/broadcast`, so a worker and
   the web process can talk without a service.
3. Inertia-style page responses: component plus props JSON, with a rendered
   Brainfuck shell for full page loads.
4. Pagination over the query and model builders with preserved query strings.
5. Fragment rendering for partial page updates.

## Next actions

1. Build the event dispatcher and its tests.
2. Add the SSE broadcaster, channel authorization and a live endpoint.
3. Add page responses, pagination and fragments with tests.
4. Update README, ROADMAP and STATE; run `composer check` and the smoke scripts;
   commit Phase 5.
