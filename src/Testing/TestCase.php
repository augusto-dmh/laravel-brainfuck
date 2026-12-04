<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Testing;

use JsonException;
use Laravel\Brainfuck\Database\Migrations\Migrator;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Kernel;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase as PHPUnit;

/**
 * Boots a throwaway application for a feature test.
 *
 * Contract:
 *   - defineConfig() adds or overrides config files before the app boots.
 *   - routes() registers the routes the test exercises.
 *   - get(), post(), put(), patch() and delete() dispatch through the kernel.
 *   - assertDatabaseHas() and friends query the test database.
 *
 * The application uses a temporary SQLite database, the array cache and the
 * sync queue, so a test never touches the demo data.
 */
abstract class TestCase extends PHPUnit
{
    protected Application $app;

    protected Router $router;

    private string $basePath = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->basePath = sys_get_temp_dir().'/bf-test-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database', 0777, true);

        $config = array_replace_recursive([
            'app' => [
                'name' => 'Laravel Brainfuck',
                'env' => 'testing',
                'debug' => true,
                'url' => 'http://localhost',
                'key' => 'test-key',
            ],
            'database' => [
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => ['driver' => 'sqlite', 'database' => $this->basePath.'/database/database.sqlite'],
                ],
            ],
            'cache' => [
                'default' => 'array',
                'stores' => ['array' => ['driver' => 'array']],
                'prefix' => '',
            ],
            'queue' => [
                'default' => 'sync',
                'connections' => ['sync' => ['driver' => 'sync']],
            ],
            'session' => [
                'driver' => 'file',
                'lifetime' => 120,
            ],
        ], $this->defineConfig());

        foreach ($config as $file => $values) {
            file_put_contents(
                $this->basePath.'/config/'.$file.'.php',
                "<?php\n\nreturn ".var_export($values, true).";\n",
            );
        }

        $this->app = new Application($this->basePath);
        $this->router = new Router();
        $this->routes($this->router);
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();
        Env::reset();

        $this->deleteDirectory($this->basePath);

        parent::tearDown();
    }

    /**
     * @return array<string, array<string, mixed>> Config file name to values.
     */
    protected function defineConfig(): array
    {
        return [];
    }

    protected function routes(Router $router): void
    {
    }

    protected function basePath(string $path = ''): string
    {
        return $this->basePath.($path === '' ? '' : '/'.$path);
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function get(string $uri, array $headers = []): TestResponse
    {
        return $this->request('GET', $uri, $headers);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    public function post(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->request(
            'POST',
            $uri,
            $headers + ['Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query($data),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    public function postJson(string $uri, array $data = [], array $headers = []): TestResponse
    {
        try {
            $body = json_encode($data, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            self::fail('Unable to encode the JSON request: '.$exception->getMessage());
        }

        return $this->request('POST', $uri, $headers + ['Content-Type' => 'application/json'], $body);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    public function put(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->request(
            'PUT',
            $uri,
            $headers + ['Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query($data),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    public function patch(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->request(
            'PATCH',
            $uri,
            $headers + ['Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query($data),
        );
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function delete(string $uri, array $headers = []): TestResponse
    {
        return $this->request('DELETE', $uri, $headers);
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function request(string $method, string $uri, array $headers = [], string $body = ''): TestResponse
    {
        $response = (new Kernel($this->router, debug: true))->handle(
            Request::create($method, $uri, $headers, $body),
        );

        return new TestResponse($response);
    }

    /**
     * Run the real migrations, by default the ones this package ships.
     */
    protected function migrate(?string $directory = null): void
    {
        $directory ??= dirname(__DIR__, 2).'/database/migrations';

        (new Migrator($this->app->db()->connection(), $directory))->migrate();
    }

    /**
     * @param  array<string, mixed>  $where
     */
    public function assertDatabaseHas(string $table, array $where): void
    {
        self::assertTrue(
            $this->databaseQuery($table, $where)->exists(),
            "The table [{$table}] has no matching row.",
        );
    }

    /**
     * @param  array<string, mixed>  $where
     */
    public function assertDatabaseMissing(string $table, array $where): void
    {
        self::assertFalse(
            $this->databaseQuery($table, $where)->exists(),
            "The table [{$table}] has an unexpected matching row.",
        );
    }

    public function assertDatabaseCount(string $table, int $count): void
    {
        self::assertSame($count, $this->app->db()->table($table)->count());
    }

    /**
     * @param  array<string, mixed>  $where
     */
    private function databaseQuery(string $table, array $where): \Laravel\Brainfuck\Database\QueryBuilder
    {
        $query = $this->app->db()->table($table);

        foreach ($where as $column => $value) {
            $query->where($column, $value);
        }

        return $query;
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
