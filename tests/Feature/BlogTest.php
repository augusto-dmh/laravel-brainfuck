<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use App\Models\Post;
use Database\Seeders\PostSeeder;
use Laravel\Brainfuck\Database\Migrations\Migrator;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Kernel;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class BlogTest extends TestCase
{
    private string $basePath = '';

    private Application $application;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-blog-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database/migrations', 0777, true);

        $database = $this->basePath.'/database/database.sqlite';

        file_put_contents($this->basePath.'/config/app.php', <<<'PHP'
<?php

return [
    'name' => 'Blog Test',
    'env' => 'testing',
    'debug' => true,
    'url' => 'http://localhost',
];
PHP);

        file_put_contents(
            $this->basePath.'/config/database.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => ['driver' => 'sqlite', 'database' => $database],
                ],
            ], true).";\n",
        );

        $source = dirname(__DIR__, 2).'/database/migrations/2026_12_03_000001_create_posts_table.php';
        copy($source, $this->basePath.'/database/migrations/'.basename($source));

        $this->application = new Application($this->basePath);

        $migrator = new Migrator(
            $this->application->db()->connection(),
            $this->basePath.'/database/migrations',
        );
        $migrator->migrate();

        (new PostSeeder())->run();
    }

    protected function tearDown(): void
    {
        Post::setConnectionResolver(null);
        Facade::flush();
        Application::flush();

        if ($this->basePath !== '') {
            foreach (glob($this->basePath.'/database/migrations/*.php') ?: [] as $file) {
                @unlink($file);
            }

            @unlink($this->basePath.'/database/database.sqlite');
            @unlink($this->basePath.'/config/app.php');
            @unlink($this->basePath.'/config/database.php');
            @rmdir($this->basePath.'/database/migrations');
            @rmdir($this->basePath.'/database');
            @rmdir($this->basePath.'/config');
            @rmdir($this->basePath);
        }
    }

    public function testIndexListsSeededPosts(): void
    {
        $response = $this->dispatch('GET', '/blog');

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Posts from the tape', $response->body());
        self::assertStringContainsString('Brainfuck is a full-stack language now', $response->body());
        self::assertStringContainsString('Why the tape is the database of the soul', $response->body());
    }

    public function testShowRendersPostAndComments(): void
    {
        $post = Post::query()->orderBy('id')->first();

        self::assertNotNull($post);

        $response = $this->dispatch('GET', '/blog/'.$post->getKey());

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Brainfuck is a full-stack language now', $response->body());
        self::assertStringContainsString('A concerned reader', $response->body());
    }

    public function testMissingPostReturns404(): void
    {
        $response = $this->dispatch('GET', '/blog/9999');

        self::assertSame(404, $response->status());
        self::assertStringContainsString('not on the tape', $response->body());
    }

    public function testSeederIsIdempotent(): void
    {
        (new PostSeeder())->run();

        self::assertSame(2, Post::query()->count());
    }

    public function testBlogIndexEscapesPostTitles(): void
    {
        Post::create([
            'title' => '<script>alert(1)</script>',
            'body' => 'A hostile post.',
            'published_at' => date('Y-m-d H:i:s'),
        ]);

        $response = $this->dispatch('GET', '/blog');

        self::assertStringNotContainsString('<script>alert(1)</script>', $response->body());
        self::assertStringContainsString('&lt;script&gt;', $response->body());
    }

    /** @param array<string, string> $headers */
    private function dispatch(string $method, string $uri, array $headers = [], string $body = ''): Response
    {
        $router = require dirname(__DIR__, 2).'/app/routes.php';
        self::assertInstanceOf(Router::class, $router);

        return (new Kernel($router, debug: true))->handle(
            Request::create($method, $uri, $headers, $body),
        );
    }
}
