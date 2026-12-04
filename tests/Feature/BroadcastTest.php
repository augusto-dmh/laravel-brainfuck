<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Broadcasting\BroadcastManager;
use Laravel\Brainfuck\Broadcasting\BroadcastingException;
use Laravel\Brainfuck\Broadcasting\BroadcastMessage;
use Laravel\Brainfuck\Broadcasting\ShouldBroadcast;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Events\EventDispatcher;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Support\Facades\Broadcast;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class BroadcastTest extends TestCase
{
    private string $basePath = '';

    private Application $app;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-broadcast-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);

        file_put_contents(
            $this->basePath.'/config/app.php',
            "<?php\n\nreturn ".var_export([
                'name' => 'Broadcast Test',
                'env' => 'testing',
                'debug' => true,
                'url' => 'https://example.test',
                'key' => 'test-key',
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/broadcasting.php',
            "<?php\n\nreturn ".var_export([
                'driver' => 'file',
                'path' => $this->basePath.'/broadcast',
                'sse_timeout' => 0,
                'poll_ms' => 10,
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/queue.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'sync',
                'connections' => ['sync' => ['driver' => 'sync']],
            ], true).";\n",
        );

        $this->app = new Application($this->basePath);
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();

        $this->deleteDirectory($this->basePath);
    }

    public function testTheFileBroadcasterAppendsMessagesWithSequenceIds(): void
    {
        $manager = $this->manager();

        $manager->publish('notes', 'note.published', ['id' => 1]);
        $manager->publish('notes', 'note.published', ['id' => 2]);

        $messages = $manager->messages('notes');

        self::assertCount(2, $messages);
        self::assertSame(1, $messages[0]->id);
        self::assertSame('note.published', $messages[0]->event);
        self::assertSame(['id' => 1], $messages[0]->data);
        self::assertSame(2, $messages[1]->id);

        $after = $manager->messages('notes', 1);
        self::assertCount(1, $after);
        self::assertSame(2, $after[0]->id);

        self::assertSame([], $manager->messages('other'));
    }

    public function testInvalidChannelNamesAreRejected(): void
    {
        $manager = $this->manager();

        foreach (['', 'bad name', '../escape', '-leading', str_repeat('a', 101)] as $channel) {
            try {
                $manager->publish($channel, 'event');
                self::fail("The channel [{$channel}] should have been rejected.");
            } catch (BroadcastingException) {
                self::assertTrue(true);
            }
        }
    }

    public function testPublicChannelsAreOpenAndPrivateChannelsNeedAUserAndAPattern(): void
    {
        $manager = $this->manager();
        $user = new BroadcastUser(7);

        self::assertTrue($manager->authorize('notes', null));
        self::assertFalse($manager->authorize('private-notes', null));
        self::assertFalse($manager->authorize('private-notes', $user), 'No pattern means no access.');

        $manager->channel('private-notes', static fn (object $user): bool => true);
        self::assertTrue($manager->authorize('private-notes', $user));

        $manager->channel('private-secret', static fn (object $user): bool => false);
        self::assertFalse($manager->authorize('private-secret', $user));

        $manager->channel('presence-room', static fn (object $user): bool => true);
        self::assertTrue($manager->authorize('presence-room', $user));
    }

    public function testChannelPatternsPassTheirParametersToTheCallback(): void
    {
        $manager = $this->manager();
        $user = new BroadcastUser(7);

        $manager->channel('private-orders.{order}', static function (object $user, string $order): bool {
            return $order === '42';
        });

        self::assertTrue($manager->authorize('private-orders.42', $user));
        self::assertFalse($manager->authorize('private-orders.43', $user));
        self::assertFalse($manager->authorize('private-orders.42.items', $user), 'A parameter does not span a dot.');
    }

    public function testTheSseStreamFormatsMessagesAndResumesFromTheLastId(): void
    {
        $manager = $this->manager();
        $manager->publish('notes', 'note.published', ['id' => 1, 'body' => 'hello']);

        $body = $manager->stream('notes', 0, 0);

        self::assertStringContainsString('id: 1', $body);
        self::assertStringContainsString('event: note.published', $body);
        self::assertStringContainsString('data: {"id":1,"body":"hello"}', $body);

        self::assertSame(": keep-alive\n\n", $manager->stream('notes', 1, 0));

        $manager->publish('notes', 'note.published', ['id' => 2]);
        $next = $manager->stream('notes', 1, 0);

        self::assertStringContainsString('id: 2', $next);
        self::assertStringNotContainsString('id: 1', $next);
    }

    public function testTheStreamWaitsForAMessageUntilItsTimeout(): void
    {
        $started = microtime(true);
        $body = $this->manager()->stream('silent', 0, 1);
        $elapsed = microtime(true) - $started;

        self::assertSame(": keep-alive\n\n", $body);
        self::assertGreaterThanOrEqual(0.9, $elapsed);
    }

    public function testEventsThatImplementShouldBroadcastArePublishedAfterListeners(): void
    {
        $dispatcher = $this->dispatcher();

        $dispatcher->listen(BroadcastNote::class, static function (BroadcastNote $note): void {
            file_put_contents(sys_get_temp_dir().'/bf-broadcast-listener.log', 'listener:'.$note->id);
        });

        $dispatcher->dispatch(new BroadcastNote(9, 'broadcast body'));

        $messages = $this->manager()->messages('notes');

        self::assertCount(1, $messages);
        self::assertSame('note.published', $messages[0]->event);
        self::assertSame(['id' => 9, 'body' => 'broadcast body'], $messages[0]->data);

        $listenerLog = sys_get_temp_dir().'/bf-broadcast-listener.log';
        self::assertSame('listener:9', (string) file_get_contents($listenerLog));
        @unlink($listenerLog);
    }

    public function testTheFacadeAndTheHelperPublish(): void
    {
        Broadcast::publish('notes', 'facade.event', ['x' => 1]);
        broadcast('notes', 'helper.event', ['x' => 2]);

        $messages = Broadcast::messages('notes');

        self::assertCount(2, $messages);
        self::assertSame('facade.event', $messages[0]->event);
        self::assertSame('helper.event', $messages[1]->event);
        self::assertSame(['x' => 2], $messages[1]->data);
        self::assertInstanceOf(BroadcastMessage::class, $messages[1]);
    }

    private function manager(): BroadcastManager
    {
        $manager = $this->app->make(BroadcastManager::class);
        self::assertInstanceOf(BroadcastManager::class, $manager);

        return $manager;
    }

    private function dispatcher(): EventDispatcher
    {
        $dispatcher = $this->app->make(EventDispatcher::class);
        self::assertInstanceOf(EventDispatcher::class, $dispatcher);

        return $dispatcher;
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

final class BroadcastUser
{
    public function __construct(public readonly int $id)
    {
    }
}

final class BroadcastNote implements ShouldBroadcast
{
    public function __construct(
        public readonly int $id,
        public readonly string $body,
    ) {
    }

    /**
     * @return list<string>
     */
    public function broadcastOn(): array
    {
        return ['notes'];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return ['id' => $this->id, 'body' => $this->body];
    }

    public function broadcastAs(): string
    {
        return 'note.published';
    }
}
