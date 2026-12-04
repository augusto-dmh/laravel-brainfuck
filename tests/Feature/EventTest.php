<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Events\CallQueuedListener;
use Laravel\Brainfuck\Events\EventDispatcher;
use Laravel\Brainfuck\Events\EventException;
use Laravel\Brainfuck\Events\ShouldQueue;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Queue\FailedJobRepository;
use Laravel\Brainfuck\Queue\JobPayload;
use Laravel\Brainfuck\Queue\QueueManager;
use Laravel\Brainfuck\Queue\Worker;
use Laravel\Brainfuck\Support\Facades\Event as EventFacade;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use stdClass;

final class EventTest extends TestCase
{
    private string $basePath = '';

    private string $log = '';

    private Application $app;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-events-'.bin2hex(random_bytes(4));
        $this->log = $this->basePath.'/events.log';
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database', 0777, true);

        file_put_contents(
            $this->basePath.'/config/app.php',
            "<?php\n\nreturn ".var_export([
                'name' => 'Event Test',
                'env' => 'testing',
                'debug' => true,
                'url' => 'https://example.test',
                'key' => 'test-key',
                'event_log' => $this->log,
            ], true).";\n",
        );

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
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();

        $this->deleteDirectory($this->basePath);
    }

    public function testClosuresReceiveObjectEventsAndStringPayloads(): void
    {
        $dispatcher = $this->dispatcher();

        $dispatcher->listen(UserRegistered::class, function (UserRegistered $event): void {
            file_put_contents($this->log, 'object:'.$event->email, FILE_APPEND);
        });

        $dispatcher->dispatch(new UserRegistered('object@example.test'));

        $dispatcher->listen('user.registered', function (string $name, mixed $payload): void {
            file_put_contents($this->log, '|string:'.$name.':'.(is_array($payload) ? (string) ($payload['id'] ?? '') : ''), FILE_APPEND);
        });

        $dispatcher->dispatch('user.registered', ['id' => 7]);

        self::assertSame('object:object@example.test|string:user.registered:7', file_get_contents($this->log));
    }

    public function testClassListenersWithHandleAndInvokeAreResolvedFromTheContainer(): void
    {
        $dispatcher = $this->dispatcher();

        $dispatcher->listen(UserRegistered::class, WriteEmailListener::class);
        $dispatcher->listen(UserRegistered::class, InvokableListener::class);

        $dispatcher->dispatch(new UserRegistered('class@example.test'));

        self::assertSame('handle:class@example.test|invoke:class@example.test', file_get_contents($this->log));
    }

    public function testWildcardsReceiveTheEventNameFirst(): void
    {
        $dispatcher = $this->dispatcher();

        $dispatcher->listen('user.*', function (string $name, mixed $event, mixed $payload): void {
            file_put_contents($this->log, $name.'|', FILE_APPEND);
        });

        $dispatcher->dispatch('user.registered', ['id' => 1]);
        $dispatcher->dispatch('user.deleted', 3);
        $dispatcher->dispatch('other.event');

        self::assertSame('user.registered|user.deleted|', file_get_contents($this->log));
    }

    public function testUntilStopsAtTheFirstNonNullResult(): void
    {
        $dispatcher = $this->dispatcher();

        $dispatcher->listen('question', static fn (): null => null);
        $dispatcher->listen('question', static fn (): string => 'first');
        $dispatcher->listen('question', static function (): void {
            self::fail('until() must stop after the first non-null result.');
        });

        self::assertSame('first', $dispatcher->until('question'));
        self::assertNull($dispatcher->until('unanswered'));
    }

    public function testSubscribersRegisterTheirOwnListeners(): void
    {
        $dispatcher = $this->dispatcher();
        $dispatcher->subscribe(new UserSubscriber($this->log));

        $dispatcher->dispatch(new UserRegistered('subscriber@example.test'));

        self::assertSame('subscriber:subscriber@example.test', file_get_contents($this->log));
    }

    public function testQueuedListenersArePushedAndRunByTheWorker(): void
    {
        $dispatcher = $this->dispatcher();
        $dispatcher->listen(UserRegistered::class, QueuedEmailListener::class);

        $dispatcher->dispatch(new UserRegistered('queued@example.test'));

        self::assertFileDoesNotExist($this->log, 'The queued listener must not run inline.');

        $queue = $this->queue();
        self::assertSame(1, $queue->size());

        $row = $this->app->db()->table('jobs')->first();
        self::assertIsArray($row);
        $payload = json_decode((string) $row['payload'], true);
        self::assertIsArray($payload);
        self::assertSame(CallQueuedListener::class, $payload['displayName']);

        $worker = new Worker($queue, new FailedJobRepository());
        self::assertSame(1, $worker->work(maxJobs: 1, stopWhenEmpty: true));

        self::assertSame('queued:queued@example.test', file_get_contents($this->log));
    }

    public function testTheFacadeTheHelperAndListenerBookkeeping(): void
    {
        $dispatcher = $this->dispatcher();

        EventFacade::listen('facade.event', function (): void {
            file_put_contents($this->log, 'facade', FILE_APPEND);
        });

        self::assertTrue(EventFacade::hasListeners('facade.event'));
        self::assertFalse(EventFacade::hasListeners('other.event'));

        event('facade.event');

        self::assertSame('facade', file_get_contents($this->log));

        EventFacade::forget('facade.event');
        self::assertFalse($dispatcher->hasListeners('facade.event'));

        $this->expectException(EventException::class);
        $dispatcher->subscribe(new stdClass());
    }

    public function testQueuedListenerPayloadsRoundTrip(): void
    {
        $job = new CallQueuedListener(QueuedEmailListener::class, new UserRegistered('payload@example.test'), null);
        $payload = JobPayload::make($job);

        self::assertSame(CallQueuedListener::class, $payload['displayName']);

        $restored = JobPayload::restore($payload);
        self::assertInstanceOf(CallQueuedListener::class, $restored);
        $restored->handle();

        self::assertSame('queued:payload@example.test', file_get_contents($this->log));
    }

    private function dispatcher(): EventDispatcher
    {
        $dispatcher = $this->app->make(EventDispatcher::class);
        self::assertInstanceOf(EventDispatcher::class, $dispatcher);

        return $dispatcher;
    }

    private function queue(): QueueManager
    {
        $queue = $this->app->make(QueueManager::class);
        self::assertInstanceOf(QueueManager::class, $queue);

        return $queue;
    }

    private function deleteDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $item) {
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

final class UserRegistered
{
    public function __construct(public readonly string $email)
    {
    }
}

final class WriteEmailListener
{
    public function handle(UserRegistered $event): void
    {
        file_put_contents((string) config('app.event_log'), 'handle:'.$event->email, FILE_APPEND);
    }
}

final class InvokableListener
{
    public function __invoke(UserRegistered $event): void
    {
        file_put_contents((string) config('app.event_log'), '|invoke:'.$event->email, FILE_APPEND);
    }
}

final class QueuedEmailListener implements ShouldQueue
{
    public function handle(UserRegistered $event): void
    {
        file_put_contents((string) config('app.event_log'), 'queued:'.$event->email, FILE_APPEND);
    }
}

final class UserSubscriber
{
    public function __construct(private readonly string $log)
    {
    }

    public function subscribe(EventDispatcher $events): void
    {
        $events->listen(UserRegistered::class, function (UserRegistered $event): void {
            file_put_contents($this->log, 'subscriber:'.$event->email, FILE_APPEND);
        });
    }
}
