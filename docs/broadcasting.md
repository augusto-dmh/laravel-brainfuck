# Broadcasting

Real-time updates are Server-Sent Events over append-only channel logs. There
is no broker: the web process and any worker share files under
`storage/framework/broadcast`, and a browser reconnects with `Last-Event-ID` so
nothing is lost or replayed twice.

## Events

The event dispatcher resolves closures, listener classes with `handle()` or
`__invoke()`, wildcard patterns and subscribers. `app/events.php` returns a
callable that receives the dispatcher once per application boot.

```php
use Laravel\Brainfuck\Support\Facades\Event;

Event::listen(PostPublished::class, SendNewsletter::class);
Event::listen('user.*', fn (string $name, $event, $payload) => /* ... */);

event(new PostPublished($post));
Event::until(new BeforePublish($post));   // stops at the first non-null result
```

A listener that implements `Events\ShouldQueue` is pushed as a
`CallQueuedListener` and runs in a [worker](queues.md).

## Broadcastable events

Implement `ShouldBroadcast` to publish the event after its synchronous
listeners ran:

```php
use Laravel\Brainfuck\Broadcasting\ShouldBroadcast;

final class NotePublished implements ShouldBroadcast
{
    public function __construct(public readonly int $id, public readonly string $body)
    {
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
```

`broadcastOn()` lists channel names, `broadcastWith()` is the JSON payload and
the optional `broadcastAs()` renames the SSE event.

## Streaming

```php
$router->get('/broadcast/{channel}', function (Request $request, string $channel): Response {
    $manager = app(BroadcastManager::class);

    if (! $manager->authorize($channel, $user)) {
        return Response::text('Forbidden', 403);
    }

    return Response::text(
        $manager->stream($channel, (int) ($request->header('Last-Event-ID') ?? 0)),
        200,
        ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache'],
    );
});
```

The stream is bounded by `broadcasting.sse_timeout` seconds. After the timeout
the response ends; EventSource reconnects and sends the last id it saw. Each
message is a `BroadcastMessage` with an increasing id, so resume is a simple
`afterId` filter.

## Channel authorization

Public channels are open. Channels beginning with `private-` or `presence-`
require a signed-in user and a matching pattern:

```php
use Laravel\Brainfuck\Support\Facades\Broadcast;

Broadcast::channel('private-orders.{order}', function ($user, string $order): bool {
    return $user->getKey() === (int) $order;
});

Broadcast::channel('presence-room.{room}', fn ($user, string $room): bool => true);
```

Parameters are passed to the callback in pattern order. A guest is always
rejected; a pattern with no matching channel definition is rejected too.

## Pages, fragments and pagination

A `Page` response is an Inertia-style payload: component, props, URL and
version. A JSON request (or `X-Inertia: true`) receives the payload; a browser
receives a shell that carries it in `data-page`.

```php
use Laravel\Brainfuck\Page\Page;

return Page::make('Posts/Index', ['posts' => $posts])
    ->title('Posts')
    ->fragment('summary', '<p>{{ count }} posts on page {{ page }}</p>', [
        'count' => '2',
        'page' => '1',
    ]);
```

`X-Fragment: summary` returns that Brainfuck-rendered fragment alone, which is
all a partial update needs. `only()`, `except()` and the
`X-Inertia-Partial-Data` / `X-Inertia-Partial-Except` headers limit the props.
`paginate()` on the query builder and on models returns a `Paginator` with the
total, last page, from/to and links that preserve the query string.

## The demo

`/live` renders a Brainfuck page with a plain `EventSource`. Posting the form at
`POST /notes` validates the body, dispatches `NotePublished`, and appends it to
the `notes` channel. The page listens for `note.published` and appends the new
note without a reload.

```javascript
var source = new EventSource('/broadcast/notes?last=' + last);
source.addEventListener('note.published', function (message) {
    var note = JSON.parse(message.data);
    // append note.id and note.body
});
```

Next: [testing](testing.md).
