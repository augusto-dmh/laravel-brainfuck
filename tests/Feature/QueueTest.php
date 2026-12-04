<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Cache\ArrayStore;
use Laravel\Brainfuck\Cache\Repository;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Queue\DatabaseQueue;
use Laravel\Brainfuck\Queue\FailedJob;
use Laravel\Brainfuck\Queue\FailedJobRepository;
use Laravel\Brainfuck\Queue\HandlesFailures;
use Laravel\Brainfuck\Queue\HasMaxTries;
use Laravel\Brainfuck\Queue\HasTimeout;
use Laravel\Brainfuck\Queue\Job;
use Laravel\Brainfuck\Queue\JobPayload;
use Laravel\Brainfuck\Queue\Jobs\BrainfuckJob;
use Laravel\Brainfuck\Queue\NullAlarm;
use Laravel\Brainfuck\Queue\QueueException;
use Laravel\Brainfuck\Queue\QueueJob;
use Laravel\Brainfuck\Queue\QueueManager;
use Laravel\Brainfuck\Queue\RestartSignal;
use Laravel\Brainfuck\Queue\SyncQueue;
use Laravel\Brainfuck\Queue\Worker;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Support\Facades\Queue as QueueFacade;
use Laravel\Brainfuck\Support\Str;
use PHPUnit\Framework\TestCase;

final class QueueTest extends TestCase
{
    private string $basePath = '';

    private Application $app;

    private string $log = '';

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-queue-'.bin2hex(random_bytes(4));
        $this->log = $this->basePath.'/jobs.log';
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database', 0777, true);

        file_put_contents($this->basePath.'/config/app.php', <<<'PHP'
<?php

return [
    'name' => 'Queue Test',
    'env' => 'testing',
    'debug' => true,
    'url' => 'https://example.test',
];
PHP);

        file_put_contents(
            $this->basePath.'/config/database.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => ['driver' => 'sqlite', 'database' => $this->basePath.'/database/database.sqlite'],
                ],
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/queue.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'database',
                'connections' => [
                    'sync' => ['driver' => 'sync'],
                    'database' => ['driver' => 'database', 'table' => 'jobs', 'retry_after' => 90],
                ],
            ], true).";\n",
        );

        $this->app = new Application($this->basePath);

        $this->app->db()->schema()->create('jobs', function (Blueprint $table): void {
            $table->string('id', 36);
            $table->primary('id');
            $table->string('queue')->index();
            $table->text('payload');
            $table->integer('attempts')->default(0);
            $table->integer('available_at');
            $table->integer('reserved_at')->nullable();
            $table->integer('created_at');
            $table->index(['queue', 'available_at']);
        });

        $this->app->db()->schema()->create('failed_jobs', function (Blueprint $table): void {
            $table->string('id', 36);
            $table->primary('id');
            $table->string('queue')->index();
            $table->text('payload');
            $table->text('exception');
            $table->integer('failed_at')->index();
        });
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();

        $this->deleteDirectory($this->basePath);
    }

    public function testJobsArePushedReservedAndDeleted(): void
    {
        $queue = $this->databaseQueue();

        $id = $queue->push(new RecordingJob($this->log, 'first'));

        self::assertSame(1, $queue->size());
        self::assertSame(1, $queue->size('default'));
        self::assertSame(0, $queue->size('other'));

        $job = $queue->pop();
        self::assertInstanceOf(QueueJob::class, $job);
        self::assertSame($id, $job->id());
        self::assertSame('default', $job->queue());
        self::assertSame(1, $job->attempts());
        self::assertSame(RecordingJob::class, $job->displayName());
        self::assertNull($queue->pop(), 'A reserved job must not be reserved twice.');

        $job->fire();
        self::assertSame('first', file_get_contents($this->log));

        $queue->delete($job);
        self::assertSame(0, $queue->size());
    }

    public function testDelayedJobsWaitForTheirTime(): void
    {
        $queue = $this->databaseQueue();

        $queue->later(60, new RecordingJob($this->log, 'later'));

        self::assertNull($queue->pop());

        $this->app->db()->table('jobs')->update(['available_at' => time() - 1]);

        $job = $queue->pop();
        self::assertInstanceOf(QueueJob::class, $job);
        self::assertSame(1, $job->attempts());
    }

    public function testTheWorkerRunsAndDeletesSuccessfulJobs(): void
    {
        $manager = $this->manager();
        $manager->push(new RecordingJob($this->log, 'worked'));

        $worker = new Worker($manager, new FailedJobRepository());

        self::assertSame(1, $worker->work(maxJobs: 1, stopWhenEmpty: true));
        self::assertSame('worked', file_get_contents($this->log));
        self::assertSame(0, $manager->size());
        self::assertSame(0, $manager->failed()->count());
    }

    public function testFailedJobsAreReleasedAndRetriedUntilTheyFail(): void
    {
        $manager = $this->manager();
        $manager->push(new FailingJob());

        $worker = new Worker($manager, new FailedJobRepository());

        self::assertSame(1, $worker->work(maxJobs: 1, stopWhenEmpty: true));
        self::assertSame(1, $manager->size());
        self::assertSame(0, $manager->failed()->count());

        $this->app->db()->table('jobs')->update(['available_at' => time() - 1]);

        self::assertSame(1, $worker->work(maxJobs: 1, stopWhenEmpty: true));
        self::assertSame(0, $manager->size());
        self::assertSame(1, $manager->failed()->count());

        $failed = $manager->failed()->all()[0];
        self::assertInstanceOf(FailedJob::class, $failed);
        self::assertSame('default', $failed->getAttribute('queue'));
        self::assertSame(FailingJob::class, $failed->getAttribute('payload')['displayName'] ?? null);
        self::assertStringContainsString('Simulated queue failure', (string) $failed->getAttribute('exception'));
    }

    public function testMaxTriesCanStopAJobOnItsFirstRun(): void
    {
        $manager = $this->manager();
        $manager->push(new FailingJob());

        $worker = new Worker($manager, new FailedJobRepository());

        self::assertSame(1, $worker->work(maxJobs: 1, maxTries: 1, stopWhenEmpty: true));
        self::assertSame(0, $manager->size());
        self::assertSame(1, $manager->failed()->count());
    }

    public function testFailedJobsCanBeRetriedAndFlushed(): void
    {
        $manager = $this->manager();
        $failed = $manager->failed()->record(
            new QueueJob('failed-1', 'default', JobPayload::make(new RecordingJob($this->log, 'retried')), 1, time()),
            new \RuntimeException('nope'),
        );

        $found = $manager->failed()->find((string) $failed->getKey());
        self::assertInstanceOf(FailedJob::class, $found);
        self::assertSame((string) $failed->getKey(), (string) $found->getKey());
        self::assertSame(1, $manager->failed()->count());

        self::assertTrue($manager->failed()->retry($failed, $manager));
        self::assertSame(0, $manager->failed()->count());
        self::assertSame(1, $manager->size());

        $job = $manager->pop();
        self::assertInstanceOf(QueueJob::class, $job);
        $job->fire();
        self::assertSame('retried', file_get_contents($this->log));

        $manager->failed()->record(
            new QueueJob('failed-2', 'default', JobPayload::make(new RecordingJob($this->log, 'x')), 1, time()),
            new \RuntimeException('nope'),
        );
        self::assertSame(1, $manager->failed()->flush());
        self::assertSame(0, $manager->failed()->count());
    }

    public function testSyncQueueRunsJobsImmediately(): void
    {
        $queue = new SyncQueue();

        $id = $queue->push(new RecordingJob($this->log, 'sync'));

        self::assertNotSame('', $id);
        self::assertSame('sync', file_get_contents($this->log));
        self::assertSame(0, $queue->size());
        self::assertNull($queue->pop());
    }

    public function testPayloadsRoundTripAndRejectInvalidData(): void
    {
        $payload = JobPayload::make(new RecordingJob($this->log, 'payload'));

        self::assertSame(RecordingJob::class, $payload['displayName']);
        self::assertSame(3, $payload['maxTries']);
        self::assertSame(0, $payload['timeout']);

        $job = JobPayload::restore($payload);
        self::assertInstanceOf(RecordingJob::class, $job);
        $job->handle();
        self::assertSame('payload', file_get_contents($this->log));

        $this->expectException(QueueException::class);
        JobPayload::restore(['job' => 'not-base64!!']);
    }

    public function testUnserializableJobsAreRejected(): void
    {
        $job = new class implements Job {
            public \Closure $closure;

            public function __construct()
            {
                $this->closure = static fn (): string => 'nope';
            }

            public function handle(): void
            {
            }
        };

        $this->expectException(QueueException::class);
        JobPayload::make($job);
    }

    public function testTheQueueFacadeAndHelpersUseTheManager(): void
    {
        $manager = $this->manager();
        self::assertSame($manager, queue());

        QueueFacade::push(new RecordingJob($this->log, 'facade'));
        self::assertSame(1, QueueFacade::size());

        dispatch(new RecordingJob($this->log, 'helper'));
        self::assertSame(2, QueueFacade::size());

        self::assertSame(2, QueueFacade::clear());
        self::assertSame(0, QueueFacade::size());
    }

    public function testBrainfuckJobsWriteTheirOutput(): void
    {
        $output = $this->basePath.'/brainfuck.log';
        $job = new BrainfuckJob('++++++++[>++++++++<-]>+.', '', $output);

        $job->handle();

        self::assertSame('A', file_get_contents($output));
    }

    public function testJobsRunInFirstInFirstOutOrder(): void
    {
        $manager = $this->manager();

        $manager->push(new RecordingJob($this->log, 'a'));
        $manager->push(new RecordingJob($this->log, 'b'));
        $manager->push(new RecordingJob($this->log, 'c'));

        $worker = new Worker($manager, new FailedJobRepository());

        self::assertSame(3, $worker->work(maxJobs: 3, stopWhenEmpty: true));
        self::assertSame('abc', file_get_contents($this->log));
    }

    public function testOrderedUuidsSortInCreationOrder(): void
    {
        $ids = [];

        for ($i = 0; $i < 500; $i++) {
            $ids[] = Str::orderedUuid();
        }

        $sorted = $ids;
        sort($sorted, SORT_STRING);

        self::assertSame($ids, $sorted);
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $ids[0],
        );
    }

    public function testJobsCarryATimeoutOnlyWhenTheyDeclareOne(): void
    {
        $payload = JobPayload::make(new RecordingJob($this->log, 'x'));
        self::assertSame(0, JobPayload::timeout($payload));

        $sleepy = JobPayload::make(new SleepyJob(1));
        self::assertSame(1, $sleepy['timeout']);

        $job = new QueueJob('id', 'default', $sleepy, 1, time());
        self::assertSame(1, $job->timeout());
    }

    public function testAJobIsInterruptedWhenItExceedsItsTimeout(): void
    {
        if (! function_exists('pcntl_alarm')) {
            self::markTestSkipped('The pcntl extension is required for hard timeouts.');
        }

        $manager = $this->manager();
        $manager->push(new SleepyJob(5));

        $worker = new Worker($manager, new FailedJobRepository());
        $started = microtime(true);
        $processed = $worker->work(maxJobs: 1, maxTries: 1, stopWhenEmpty: true, timeout: 1);
        $elapsed = microtime(true) - $started;

        self::assertSame(1, $processed);
        self::assertLessThan(4.0, $elapsed, 'The timeout should interrupt the job, not wait for it.');
        self::assertSame(0, $manager->size());
        self::assertSame(1, $manager->failed()->count());
        self::assertStringContainsString(
            'timed out',
            (string) $manager->failed()->all()[0]->getAttribute('exception'),
        );
    }

    public function testWithoutAnAlarmAnOverrunIsDetectedWhenTheJobReturns(): void
    {
        $manager = $this->manager();
        $manager->push(new SleepyJob(2));

        $worker = new Worker($manager, new FailedJobRepository(), alarm: new NullAlarm());
        $processed = $worker->work(maxJobs: 1, maxTries: 1, stopWhenEmpty: true, timeout: 1);

        self::assertSame(1, $processed);
        self::assertSame(1, $manager->failed()->count());

        $exception = (string) $manager->failed()->all()[0]->getAttribute('exception');
        self::assertStringContainsString('over its 1 second timeout', $exception);
        self::assertStringContainsString('pcntl', $exception);
    }

    public function testTheFailureHookRunsOnceTheRetriesAreExhausted(): void
    {
        $manager = $this->manager();
        $manager->push(new HookedFailingJob($this->log));

        $worker = new Worker($manager, new FailedJobRepository());

        self::assertSame(1, $worker->work(maxJobs: 1, maxTries: 1, stopWhenEmpty: true));
        self::assertSame(1, $manager->failed()->count());
        self::assertStringContainsString(
            'failed: Simulated queue failure.',
            (string) file_get_contents($this->log),
        );
    }

    public function testTheWorkerStopsWhenARestartIsRequested(): void
    {
        $cache = new Repository(new ArrayStore());
        $manager = $this->manager();
        $manager->push(new RecordingJob($this->log, 'pending'));

        $started = time();
        RestartSignal::trigger($cache);

        $stale = new Worker($manager, new FailedJobRepository(), restart: new RestartSignal($cache, $started - 5));

        self::assertSame(0, $stale->work(stopWhenEmpty: true));
        self::assertSame(1, $manager->size(), 'A restart must not consume the queue.');

        $fresh = new Worker($manager, new FailedJobRepository(), restart: new RestartSignal($cache, $started + 5));

        self::assertSame(1, $fresh->work(maxJobs: 1, stopWhenEmpty: true));
        self::assertSame('pending', file_get_contents($this->log));
    }

    public function testTheWorkerStopsWhenItReachesTheMemoryLimit(): void
    {
        $manager = $this->manager();
        $manager->push(new RecordingJob($this->log, 'a'));
        $manager->push(new RecordingJob($this->log, 'b'));

        $worker = new Worker($manager, new FailedJobRepository());

        self::assertSame(1, $worker->work(maxJobs: 5, stopWhenEmpty: true, memory: 1));
        self::assertTrue($worker->stoppedForMemory());
        self::assertSame(1, $manager->size());
    }

    public function testStopLeavesTheQueueUntouchedAndRestoresSignalHandlers(): void
    {
        $manager = $this->manager();
        $manager->push(new RecordingJob($this->log, 'pending'));

        if (function_exists('pcntl_signal')) {
            pcntl_signal(SIGTERM, SIG_IGN);
        }

        $worker = new Worker($manager, new FailedJobRepository());
        $worker->stop();

        self::assertSame(0, $worker->work(stopWhenEmpty: true));
        self::assertTrue($worker->shouldStop());
        self::assertSame(1, $manager->size());

        if (function_exists('pcntl_signal_get_handler') && function_exists('pcntl_signal')) {
            self::assertSame(SIG_DFL, pcntl_signal_get_handler(SIGTERM));
            pcntl_signal(SIGTERM, SIG_DFL);
        }
    }

    private function manager(): QueueManager
    {
        $manager = $this->app->make(QueueManager::class);
        self::assertInstanceOf(QueueManager::class, $manager);

        return $manager;
    }

    private function databaseQueue(): DatabaseQueue
    {
        $queue = new DatabaseQueue($this->app->db()->connection(), 'jobs');

        return $queue;
    }

    private function deleteDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $items = scandir($path) ?: [];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $full = $path.'/'.$item;

            if (is_dir($full)) {
                $this->deleteDirectory($full);

                continue;
            }

            @unlink($full);
        }

        @rmdir($path);
    }
}

final class RecordingJob implements Job
{
    public function __construct(
        private readonly string $log,
        private readonly string $value,
    ) {
    }

    public function handle(): void
    {
        file_put_contents($this->log, $this->value, FILE_APPEND);
    }
}

final class FailingJob implements Job, HasMaxTries
{
    public function handle(): void
    {
        throw new \RuntimeException('Simulated queue failure.');
    }

    public function maxTries(): int
    {
        return 2;
    }
}

final class SleepyJob implements Job, HasMaxTries, HasTimeout
{
    public function __construct(private readonly int $seconds)
    {
    }

    public function handle(): void
    {
        sleep($this->seconds);
    }

    public function maxTries(): int
    {
        return 1;
    }

    public function timeout(): int
    {
        return 1;
    }
}

final class HookedFailingJob implements Job, HandlesFailures
{
    public function __construct(private readonly string $log)
    {
    }

    public function handle(): void
    {
        throw new \RuntimeException('Simulated queue failure.');
    }

    public function failed(\Throwable $exception): void
    {
        file_put_contents($this->log, 'failed: '.$exception->getMessage(), FILE_APPEND);
    }
}
