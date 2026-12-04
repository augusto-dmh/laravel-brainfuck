# Queues

A job is a PHP class with `handle()`, or a Brainfuck program wrapped in
`BrainfuckJob`. The queue serializes the job, stores it, and a worker restores
and runs it. The process that answers the request does not have to be the
process that does the work.

## Jobs

```php
use Laravel\Brainfuck\Queue\Job;

final class SendDigest implements Job
{
    public function __construct(private readonly string $email)
    {
    }

    public function handle(): void
    {
        // Real work.
    }
}

dispatch(new SendDigest('reader@example.com'));
queue()->later(300, new SendDigest('later@example.com'));
```

Implement `HasMaxTries` and `HasTimeout` to carry per-job policy in the payload;
implement `HandlesFailures` to receive the terminal exception. Payloads use PHP
serialization, so constructor data and nested value objects survive. Closures
and resources are rejected with a clear `QueueException`.

A Brainfuck program is a job too:

```php
use Laravel\Brainfuck\Queue\Jobs\BrainfuckJob;

dispatch(new BrainfuckJob('++++++++[>++++++++<-]>+.', '', storage_path('logs/hello.log')));
```

## Drivers

| Connection | Behaviour |
|---|---|
| `sync` | Runs the job in the current process; used in tests and the demo default |
| `database` | Stores a row in `jobs`; any worker process can pick it up |

The database driver reserves a row with an atomic conditional `UPDATE`, so two
workers never own the same job. A reservation older than `retry_after` becomes
available again. Job ids are UUIDv7 with sequence bits, so `ORDER BY id` is
first in, first out on SQLite, MySQL and PostgreSQL.

```dotenv
QUEUE_CONNECTION=database
QUEUE_RETRY_AFTER=90
```

## Workers

```bash
php artisan queue:work [--queue=default] [--once] [--max-jobs=...] [--sleep=1]
                       [--tries=...] [--timeout=60] [--memory=128] [--backoff=1]
                       [--stop-when-empty]
```

- A failing job is released with `backoff × attempts` seconds of delay until
  its attempts are exhausted.
- An exhausted job is written to `failed_jobs` and its `failed(Throwable)` hook
  runs when the job implements `HandlesFailures`.
- Timeouts use `pcntl` `SIGALRM`: the handler throws `TimeoutException` into the
  job, and a second alarm exits if the job swallows it. Without `pcntl`, an
  overrun is detected when the job returns.
- `SIGTERM` and `SIGINT` stop the worker after the current job. `--memory`
  restarts it above the limit with exit code 12.
- `queue:restart` writes a timestamp that every worker reads, so a deploy can
  retire old workers after their current job.

Inspect and recover:

```bash
php artisan queue:failed
php artisan queue:retry <id|--all>
php artisan queue:flush
php artisan queue:clear --queue=default
php artisan queue:restart
```

Inside PHPUnit, start the worker with `--memory=0` (or pass `memory: 0` to
`Worker::work()`): the test process can exceed the 128 MB default and the
worker would exit 12 after doing the work.

## Queued notifications

A notification implements `ShouldQueue` and uses the `Queueable` trait. The
sender pushes a `SendQueuedNotifications` job instead of delivering; the worker
then delivers on every channel.

```php
use Laravel\Brainfuck\Mail\Message;
use Laravel\Brainfuck\Notifications\Notification;
use Laravel\Brainfuck\Notifications\Queueable;
use Laravel\Brainfuck\Notifications\ShouldQueue;

final class CommentPosted extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): Message
    {
        return (new Message())->subject('New comment')->text('Someone replied.');
    }

    public function toDatabase(object $notifiable): array
    {
        return ['message' => 'Someone replied.'];
    }
}

$author->notify(new CommentPosted());
$author->notify((new CommentPosted())->delay(60)->onQueue('mail')->tries(5));
```

`notifyNow()` delivers immediately even for a queued notification. The demo's
`POST /blog/{id}/comments` notifies the post author this way: with
`QUEUE_CONNECTION=sync` the mail and database rows appear immediately, and with
`database` they wait for a worker.

## Queued event listeners

A listener that implements `Events\ShouldQueue` is pushed as a
`CallQueuedListener` and runs in a worker, exactly like a notification. See
[broadcasting](broadcasting.md) for the event side.

## Scheduling

`app/schedule.php` returns a `Schedule`. Point cron at `schedule:run` every
minute, or run `schedule:work` in the foreground while developing.

```php
$schedule->call(fn () => cache()->forget('report'))->everyFiveMinutes();
$schedule->command('queue:work --once')->everyMinute()->withoutOverlapping();
$schedule->job(new RebuildIndex())->dailyAt('03:30');
$schedule->exec('git -C /srv/app pull')->hourly();

$schedule->command('blog:digest')
    ->daily()
    ->withoutOverlapping()
    ->description('Mail a digest of the last week of posts');
```

The cron parser handles `*`, lists, ranges, steps and month/weekday names, and
applies the standard either-match rule when both day-of-month and weekday are
restricted. Events support `when()`, `environments()`, `timezone()`,
`withoutOverlapping()` and `onOneServer()`. Overlap locks are advisory
`flock()` files under `storage/framework/locks`; the operating system releases
them if the holder dies, so there is no stale-lock timeout to tune.

```bash
php artisan schedule:list               # expressions, tasks and next run
php artisan schedule:run                # run what is due now
php artisan schedule:work --interval=60  # loop in the foreground
php artisan schedule:test 3             # run the third task immediately
```

Next: [workflows](workflows.md).
