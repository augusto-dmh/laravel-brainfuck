<?php

declare(strict_types=1);

// End-to-end proof for Phase 5: events, queued listeners, broadcasting, pages
// and pagination, against a real application and a real SQLite database.
//
// Run with: php scripts/phase5-smoke.php

require dirname(__DIR__).'/vendor/autoload.php';

use Laravel\Brainfuck\Broadcasting\BroadcastManager;
use Laravel\Brainfuck\Broadcasting\ShouldBroadcast;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Events\EventDispatcher;
use Laravel\Brainfuck\Events\ShouldQueue;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Page\Page;

final class SmokeEvent
{
    public function __construct(public readonly string $name)
    {
    }
}

final class SmokeQueuedListener implements ShouldQueue
{
    public function handle(SmokeEvent $event): void
    {
        file_put_contents((string) config('app.event_log'), 'queued:'.$event->name, FILE_APPEND);
    }
}

final class SmokeBroadcast implements ShouldBroadcast
{
    public function __construct(
        public readonly int $id,
        public readonly string $body,
    ) {
    }

    public function broadcastOn(): array
    {
        return ['notes'];
    }

    public function broadcastWith(): array
    {
        return ['id' => $this->id, 'body' => $this->body];
    }

    public function broadcastAs(): string
    {
        return 'note.published';
    }
}

function check(bool $condition, string $label): void
{
    if (! $condition) {
        fwrite(STDERR, 'FAIL: '.$label.PHP_EOL);
        exit(1);
    }

    fwrite(STDOUT, 'ok: '.$label.PHP_EOL);
}

$root = sys_get_temp_dir().'/bf-phase5-smoke-'.bin2hex(random_bytes(4));
mkdir($root.'/config', 0777, true);
$log = $root.'/events.log';

file_put_contents($root.'/config/app.php', "<?php\n\nreturn ['name' => 'Smoke', 'env' => 'testing', 'debug' => true, 'key' => 'smoke', 'event_log' => ".var_export($log, true)."];\n");
file_put_contents($root.'/config/database.php', "<?php\n\nreturn ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ".var_export($root.'/smoke.sqlite', true)."]]];\n");
file_put_contents($root.'/config/queue.php', "<?php\n\nreturn ['default' => 'sync', 'connections' => ['sync' => ['driver' => 'sync']]];\n");
file_put_contents($root.'/config/cache.php', "<?php\n\nreturn ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']], 'prefix' => ''];\n");
file_put_contents($root.'/config/broadcasting.php', "<?php\n\nreturn ['driver' => 'file', 'path' => ".var_export($root.'/broadcast', true).", 'sse_timeout' => 0, 'poll_ms' => 10];\n");

$app = new Application($root);

// Events: a closure, a queued listener and a wildcard, in registration order.
$dispatcher = $app->make(EventDispatcher::class);
check($dispatcher instanceof EventDispatcher, 'the event dispatcher resolves from the container');

$dispatcher->listen(SmokeEvent::class, static function (SmokeEvent $event): void {
    file_put_contents((string) config('app.event_log'), 'sync:'.$event->name, FILE_APPEND);
});
$dispatcher->listen(SmokeEvent::class, SmokeQueuedListener::class);
$dispatcher->listen('smoke.*', static function (string $name): void {
    file_put_contents((string) config('app.event_log'), '|'.$name, FILE_APPEND);
});

$dispatcher->dispatch(new SmokeEvent('go'));
$dispatcher->dispatch('smoke.registered');

check(
    file_get_contents($log) === 'sync:goqueued:go|smoke.registered',
    'listeners ran in order and the queued listener ran through the sync queue',
);

// Broadcasting: an event publishes itself, then the SSE body carries it.
$broadcaster = $app->make(BroadcastManager::class);
check($broadcaster instanceof BroadcastManager, 'the broadcast manager resolves from the container');

$dispatcher->dispatch(new SmokeBroadcast(1, 'hello tape'));

$messages = $broadcaster->messages('notes');
check(count($messages) === 1 && $messages[0]->event === 'note.published', 'the event published itself to its channel');
check($messages[0]->data === ['id' => 1, 'body' => 'hello tape'], 'the broadcast payload is the event data');

$sse = $broadcaster->stream('notes', 0, 0);
check(str_contains($sse, 'id: 1') && str_contains($sse, 'data: {"id":1,"body":"hello tape"}'), 'the SSE body formats the message');

$broadcaster->channel('private-room.{id}', static fn (object $user, string $id): bool => $id === '7');
check(! $broadcaster->authorize('private-room.7', null), 'a private channel rejects guests');
check($broadcaster->authorize('private-room.7', new stdClass()), 'a private channel accepts an authorized user');
check(! $broadcaster->authorize('private-room.8', new stdClass()), 'authorization receives the channel parameter');

// Pages: JSON for Inertia, a shell for browsers, fragments on request.
$page = Page::make('Smoke/Page', ['answer' => 42])
    ->title('Smoke page')
    ->fragment('summary', '<p>{{ answer }} is the answer.</p>', ['answer' => '42']);

$json = json_decode($page->toResponse(Request::create('GET', '/smoke', ['X-Inertia' => 'true']))->body(), true);
check(is_array($json) && $json['component'] === 'Smoke/Page' && $json['props'] === ['answer' => 42], 'an Inertia request receives the page payload');

$shell = $page->toResponse(Request::create('GET', '/smoke'))->body();
check(str_contains($shell, '<title>Smoke page</title>') && str_contains($shell, '<p>42 is the answer.</p>'), 'a browser receives the shell with its fragment');

$fragment = $page->toResponse(Request::create('GET', '/smoke', ['X-Fragment' => 'summary']))->body();
check($fragment === '<p>42 is the answer.</p>', 'a fragment request receives the fragment alone');

// Pagination over a real table.
$app->db()->schema()->create('items', function (Blueprint $table): void {
    $table->id();
    $table->string('name');
});

for ($index = 1; $index <= 5; $index++) {
    $app->db()->table('items')->insert(['name' => 'item '.$index]);
}

$pageOfItems = $app->db()->table('items')->orderBy('id')->paginate(2, 2, '/items', ['q' => 'x']);

check($pageOfItems->total() === 5, 'pagination counts the whole result set');
check($pageOfItems->lastPage() === 3 && $pageOfItems->count() === 2, 'pagination limits the page and counts the last page');
check($pageOfItems->items()[0]['name'] === 'item 3', 'pagination offsets the page');
check($pageOfItems->url(3) === '/items?q=x&page=3', 'pagination links keep the query string');

foreach (glob($root.'/{,*/}*', GLOB_BRACE) ?: [] as $item) {
    if (is_file($item)) {
        @unlink($item);
    }
}

foreach ([$root.'/broadcast', $root.'/config', $root] as $directory) {
    @rmdir($directory);
}

fwrite(STDOUT, PHP_EOL.'Phase 5 smoke: all checks passed.'.PHP_EOL);
