# Testing

The test client boots a throwaway application with SQLite, the array cache and
the sync queue. A feature test sends real requests through the kernel, asserts
the response and queries the database, so no server is involved and the demo
data is never touched.

```php
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Testing\TestCase;

final class PostTest extends TestCase
{
    protected function routes(Router $router): void
    {
        $router->get('/posts/{id}', static fn (string $id): Response => Response::json(['id' => $id]));
        $router->post('/posts', static fn (): Response => Response::redirect('/posts'));
    }

    public function testItWorks(): void
    {
        $this->get('/posts/7')->assertOk()->assertJsonPath('id', '7');
        $this->post('/posts', ['title' => 'Hi'])->assertRedirect('/posts');
        $this->assertDatabaseHas('posts', ['title' => 'Hi']);
    }
}
```

## Hooks and helpers

| Member | Purpose |
|---|---|
| `defineConfig()` | Add or override config files before the application boots |
| `routes(Router $router)` | Register the routes the test exercises |
| `migrate()` | Run the real migrations |
| `get/post/put/patch/delete` | Dispatch through the kernel |
| `postJson()` | JSON body, `application/json` |
| `postFiles()` | Form fields plus `UploadedFile` objects |
| `actingAs($user)` | Sign a user in for all following requests |
| `csrfToken()` | The session token for the acting user |
| `assertDatabaseHas/Missing/Count` | Query the test database |

`actingAs()` writes a real session through the session manager and keeps its
cookie, so `csrfToken()` works with the CSRF middleware:

```php
$this->actingAs($reader);

$this->post('/blog/1/comments', [
    '_token' => $this->csrfToken(),
    'body' => 'A tested comment.',
])->assertRedirect('/blog/1');

$this->assertDatabaseHas('comments', ['body' => 'A tested comment.']);
```

Register `StartSession` on the test router when a route reads the session.
Session cookies returned by a response are kept for the next request, so a
login round-trip works exactly as it does in a browser.

## Uploads

```php
use Laravel\Brainfuck\Http\UploadedFile;

$png = UploadedFile::fake('cover.png', $pngBytes);   // a real temporary file

$this->actingAs($author);
$this->postFiles('/blog/1/image', ['image' => $png], ['_token' => $this->csrfToken()]);
```

`UploadedFile::fake()` creates a real temp file, so `image`, `mimes` and `max`
inspect it the same way a browser upload does.

## Testing queued work

The kit defaults to the sync queue. For a real queue round-trip, switch the
connection and drive the worker:

```php
$this->app->config()->set('queue.default', 'database');
$this->migrate();

// ... the request that dispatches the job ...

$manager = $this->app->make(QueueManager::class);
$worker = new Worker($manager, new FailedJobRepository());
$worker->work(maxJobs: 1, stopWhenEmpty: true, memory: 0);
```

Pass `memory: 0` (or `--memory=0` on the CLI): the test process can exceed the
128 MB default and the worker would exit 12 after finishing the job.

## Factories and generators

The demo factories live in `database/factories`:

```php
$user = UserFactory::new()->create();
$post = PostFactory::new()->create(['user_id' => $user->getKey()]);
$comments = CommentFactory::new()->count(3)->createMany(['post_id' => $post->getKey()]);
```

`Database\Factory` provides `new()`, `count()`, `state()`, `make()`, `create()`
and `createMany()`. Generators scaffold new files and refuse to overwrite:

```bash
php artisan make:controller PostController
php artisan make:middleware EnsureToken
php artisan make:job SendDigest
php artisan make:policy PostPolicy
php artisan make:test PostTest
php artisan make:factory PostFactory
php artisan make:seeder PostSeeder
```

## Running the suite

```bash
composer test        # PHPUnit
composer analyse     # PHPStan level 8 over src/
composer check       # both
```

The suite covers the parser, interpreter, compiler parity, templates, routing,
middleware, sessions, CSRF, validation, auth, cache, storage, mail,
notifications, queues, workflows, the scheduler, events, broadcasting, pages,
the CLI and the demo application.

End-to-end scripts start a real server and use real HTTP:

```bash
bash scripts/smoke.sh
bash scripts/auth-smoke.sh
bash scripts/cli-smoke.sh
bash scripts/serve-smoke.sh
bash scripts/http-client-smoke.sh
bash scripts/queue-smoke.sh
bash scripts/phase5-smoke.sh
```

`auth-smoke.sh` exercises the demo blog for real: CSRF rejection, posting a
comment, the queued notification in the mail log, a 403 for a non-author upload,
deleting one's own comment, flashed validation errors and a real multipart PNG
upload. `cli-smoke.sh` runs `blog:digest`.

CI runs PHP 8.2 and 8.3, `composer check` and the smoke scripts on every push
and pull request (`.github/workflows/ci.yml`).

Back to the [documentation index](README.md).
