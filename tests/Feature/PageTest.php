<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Page\Page;
use Laravel\Brainfuck\Page\Paginator;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class PageTest extends TestCase
{
    private string $basePath = '';

    private Application $app;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-page-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database', 0777, true);

        file_put_contents(
            $this->basePath.'/config/app.php',
            "<?php\n\nreturn ".var_export([
                'name' => 'Page Test',
                'env' => 'testing',
                'debug' => true,
                'url' => 'https://example.test',
                'key' => 'test-key',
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

        $this->app = new Application($this->basePath);

        $this->app->db()->schema()->create('notes', function (Blueprint $table): void {
            $table->id();
            $table->string('body');
            $table->timestamps();
        });

        for ($index = 1; $index <= 5; $index++) {
            $this->app->db()->table('notes')->insert([
                'body' => 'note '.$index,
                'created_at' => '2026-12-04 10:00:00',
                'updated_at' => '2026-12-04 10:00:00',
            ]);
        }
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();

        $this->deleteDirectory($this->basePath);
    }

    public function testTheQueryBuilderPaginatesAndBuildsLinks(): void
    {
        $page = $this->app->db()->table('notes')
            ->orderBy('id')
            ->paginate(perPage: 2, page: 2, path: '/notes', query: ['q' => 'tape']);

        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(5, $page->total());
        self::assertSame(2, $page->perPage());
        self::assertSame(2, $page->currentPage());
        self::assertSame(3, $page->lastPage());
        self::assertSame(2, $page->count());
        self::assertSame('note 3', $page->items()[0]['body']);
        self::assertSame('note 4', $page->items()[1]['body']);
        self::assertSame(3, $page->from());
        self::assertSame(4, $page->to());
        self::assertTrue($page->hasMorePages());
        self::assertFalse($page->isEmpty());

        self::assertSame('/notes?q=tape&page=3', $page->url(3));

        $links = $page->links();
        self::assertCount(3, $links);
        self::assertTrue($links[1]['active']);
        self::assertFalse($links[0]['active']);
        self::assertSame('/notes?q=tape&page=1', $links[0]['url']);

        $array = $page->toArray();
        self::assertSame(2, $array['current_page']);
        self::assertSame(3, $array['last_page']);
        self::assertSame(5, $array['total']);
        self::assertArrayHasKey('links', $array);

        $encoded = json_encode($page);
        self::assertIsString($encoded);
        self::assertStringContainsString('"last_page":3', $encoded);
    }

    public function testModelQueriesPaginateIntoModels(): void
    {
        $page = Note::query()->orderBy('id')->paginate(perPage: 2, page: 3, path: '/notes');

        self::assertCount(1, $page->items());
        self::assertContainsOnlyInstancesOf(Note::class, $page->items());
        self::assertSame(1, $page->count());
        self::assertSame(5, $page->total());
        self::assertFalse($page->hasMorePages());
        self::assertSame('/notes?page=3', $page->url(3));
    }

    public function testTheLastPageHandlesAnExactDivisionAndAnEmptySet(): void
    {
        $exact = Paginator::make([1, 2], 4, 2, 2);
        self::assertSame(2, $exact->lastPage());
        self::assertFalse($exact->hasMorePages());

        $empty = Paginator::make([], 0, 15);
        self::assertSame(1, $empty->lastPage());
        self::assertTrue($empty->isEmpty());
        self::assertNull($empty->from());
        self::assertNull($empty->to());
        self::assertSame('/notes?page=1', Paginator::make([], 0, 15, 1, '/notes')->url(1));
    }

    public function testAPageReturnsJsonToInertiaAndToJsonClients(): void
    {
        $page = Page::make('Notes/Index', ['notes' => ['a', 'b'], 'secret' => 'hidden'])
            ->title('Notes');

        $inertia = $page->toResponse(Request::create('GET', '/notes', ['X-Inertia' => 'true']));

        self::assertSame(200, $inertia->status());
        self::assertSame('application/json', $inertia->header('Content-Type'));
        self::assertSame('true', $inertia->header('X-Inertia'));
        self::assertSame('X-Inertia', $inertia->header('Vary'));

        $decoded = json_decode($inertia->body(), true);
        self::assertIsArray($decoded);
        self::assertSame('Notes/Index', $decoded['component']);
        self::assertSame(['notes' => ['a', 'b'], 'secret' => 'hidden'], $decoded['props']);
        self::assertSame('1', $decoded['version']);
        self::assertStringContainsString('/notes', (string) $decoded['url']);

        $asJson = $page->toResponse(Request::create('GET', '/notes', ['Accept' => 'application/json']));
        self::assertSame('application/json', $asJson->header('Content-Type'));
    }

    public function testAPageReturnsAShellAndRendersFragments(): void
    {
        $page = Page::make('Notes/Index', ['count' => 2])
            ->title('The notes')
            ->fragment('count', '<p>{{ count }} notes</p>', ['count' => 2])
            ->fragment('footer', '<footer>Fin</footer>');

        $response = $page->toResponse(Request::create('GET', '/notes'));

        self::assertSame(200, $response->status());
        self::assertSame('text/html; charset=UTF-8', $response->header('Content-Type'));
        self::assertStringContainsString('<title>The notes</title>', $response->body());
        self::assertStringContainsString('id="page" data-page="', $response->body());
        self::assertStringContainsString('<section id="fragment-count" data-fragment="count"><p>2 notes</p></section>', $response->body());
        self::assertStringContainsString('<footer>Fin</footer>', $response->body());
        self::assertStringNotContainsString('{{', $response->body());

        $fragment = $page->toResponse(Request::create('GET', '/notes', ['X-Fragment' => 'count']));

        self::assertSame(200, $fragment->status());
        self::assertSame('<p>2 notes</p>', $fragment->body());
        self::assertSame('X-Fragment', $fragment->header('Vary'));

        $missing = $page->toResponse(Request::create('GET', '/notes', ['X-Fragment' => 'nope']));
        self::assertSame(404, $missing->status());
    }

    public function testPropsCanBeLimitedByThePageAndByPartialReloads(): void
    {
        $page = Page::make('Notes/Index', ['notes' => [1], 'secret' => 'hidden', 'meta' => ['a' => 1]]);

        $only = $page->only(['notes'])->toResponse(Request::create('GET', '/notes', ['X-Inertia' => 'true']));
        self::assertSame(['notes' => [1]], $this->props($only));

        $except = $page->except('secret')->toResponse(Request::create('GET', '/notes', ['X-Inertia' => 'true']));
        self::assertSame(['notes' => [1], 'meta' => ['a' => 1]], $this->props($except));

        $partial = $page->toResponse(Request::create('GET', '/notes', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Notes/Index',
            'X-Inertia-Partial-Data' => 'notes,meta',
        ]));
        self::assertSame(['notes' => [1], 'meta' => ['a' => 1]], $this->props($partial));

        $excluded = $page->toResponse(Request::create('GET', '/notes', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Notes/Index',
            'X-Inertia-Partial-Except' => 'secret',
        ]));
        self::assertSame(['notes' => [1], 'meta' => ['a' => 1]], $this->props($excluded));

        $otherComponent = $page->toResponse(Request::create('GET', '/notes', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Other/Page',
            'X-Inertia-Partial-Data' => 'notes',
        ]));
        self::assertSame(['notes' => [1], 'secret' => 'hidden', 'meta' => ['a' => 1]], $this->props($otherComponent));
    }

    public function testPagesAreImmutableAndSerializable(): void
    {
        $page = Page::make('A', ['x' => 1]);
        $changed = $page->with('y', 2)->title('T')->url('/a')->version('9');

        self::assertSame(['x' => 1], $page->props());
        self::assertSame(['x' => 1, 'y' => 2], $changed->props());
        self::assertSame('A', $changed->component());

        $array = $changed->toArray();
        self::assertSame('A', $array['component']);
        self::assertSame('/a', $array['url']);
        self::assertSame('9', $array['version']);
        self::assertStringContainsString('"component":"A"', (string) json_encode($changed));
    }

    /**
     * @return array<string, mixed>
     */
    private function props(\Laravel\Brainfuck\Http\Response $response): array
    {
        $decoded = json_decode($response->body(), true);
        self::assertIsArray($decoded);
        $props = $decoded['props'] ?? null;
        self::assertIsArray($props);

        return $props;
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

final class Note extends Model
{
    protected string $table = 'notes';

    protected bool $incrementing = true;

    /** @var list<string> */
    protected array $fillable = ['body'];
}
