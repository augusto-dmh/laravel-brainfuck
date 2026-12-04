<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Console\Application as Console;
use Laravel\Brainfuck\Console\Repl;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class GeneratorTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/bf-generator-'.bin2hex(random_bytes(4));
        mkdir($this->root.'/config', 0777, true);
        mkdir($this->root.'/database/migrations', 0777, true);

        file_put_contents(
            $this->root.'/config/app.php',
            "<?php\n\nreturn ".var_export([
                'name' => 'Generator Test',
                'env' => 'testing',
                'debug' => true,
                'url' => 'https://example.test',
                'key' => 'test-key',
            ], true).";\n",
        );

        file_put_contents(
            $this->root.'/config/database.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => ['driver' => 'sqlite', 'database' => $this->root.'/database/database.sqlite'],
                ],
            ], true).";\n",
        );

        foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [] as $source) {
            copy($source, $this->root.'/database/migrations/'.basename($source));
        }

        new Application($this->root);
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();
        Env::reset();

        $this->deleteDirectory($this->root);
    }

    public function testEveryGeneratorWritesAValidPhpFile(): void
    {
        $cases = [
            ['make:controller', 'PostController', 'app/Http/Controllers/PostController.php', 'final class PostController'],
            ['make:controller', 'Admin', 'app/Http/Controllers/AdminController.php', 'final class AdminController'],
            ['make:middleware', 'EnsureToken', 'app/Http/Middleware/EnsureToken.php', 'final class EnsureToken'],
            ['make:job', 'SendDigest', 'app/Jobs/SendDigest.php', 'implements Job'],
            ['make:policy', 'Post', 'app/Policies/PostPolicy.php', 'final class PostPolicy'],
            ['make:test', 'PostTest', 'tests/Feature/PostTest.php', 'extends TestCase'],
            ['make:factory', 'Post', 'database/factories/PostFactory.php', 'protected string $model = Post::class;'],
            ['make:seeder', 'User', 'database/seeders/UserSeeder.php', 'final class UserSeeder extends Seeder'],
            ['make:model', 'Widget', 'app/Models/Widget.php', 'final class Widget extends Model'],
        ];

        foreach ($cases as [$command, $name, $path, $expected]) {
            [$code, $out] = $this->runCli([$command, $name]);
            self::assertSame(0, $code, $command.' failed: '.$out);
            self::assertFileExists($this->root.'/'.$path);
            self::assertStringContainsString($expected, (string) file_get_contents($this->root.'/'.$path));
            $this->assertValidPhp($this->root.'/'.$path);
        }
    }

    public function testGeneratorsRefuseToOverwriteAndExplainTheirUsage(): void
    {
        [$code] = $this->runCli(['make:job', 'SendDigest']);
        self::assertSame(0, $code);

        [$code, $out] = $this->runCli(['make:job', 'SendDigest']);
        self::assertSame(1, $code);
        self::assertStringContainsString('Already exists', $out);

        [$code, , $err] = $this->runCli(['make:job']);
        self::assertSame(1, $code);
        self::assertStringContainsString('Usage:', $err);

        [$code, , $err] = $this->runCli(['make:controller']);
        self::assertSame(1, $code);
        self::assertStringContainsString('Usage:', $err);
    }

    public function testDbShowListsTablesAndRowCounts(): void
    {
        [$code] = $this->runCli(['migrate']);
        self::assertSame(0, $code);

        [$code, $out] = $this->runCli(['db:show']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Connection: sqlite', $out);
        self::assertStringContainsString('posts', $out);
        self::assertStringContainsString('jobs', $out);
    }

    public function testTheReplEvaluatesProgramsAndReportsErrors(): void
    {
        $input = fopen('php://memory', 'r+');
        $output = fopen('php://memory', 'r+');
        self::assertIsResource($input);
        self::assertIsResource($output);

        fwrite($input, "++++++++[>++++++++<-]>+.\n:help\n[\n:quit\n");
        rewind($input);

        $code = (new Repl())->run($input, $output);
        rewind($output);
        $text = (string) stream_get_contents($output);

        self::assertSame(0, $code);
        self::assertStringContainsString('A', $text);
        self::assertStringContainsString('Commands:', $text);
        self::assertStringContainsString('Error:', $text);
        self::assertStringContainsString('Bye.', $text);
    }

    private function assertValidPhp(string $path): void
    {
        $output = [];
        $code = 0;
        exec('php -l '.escapeshellarg($path).' 2>&1', $output, $code);

        self::assertSame(0, $code, 'Invalid PHP in '.$path.': '.implode(' ', $output));
    }

    /**
     * @param  list<string>  $arguments
     * @return array{0: int, 1: string, 2: string}
     */
    private function runCli(array $arguments): array
    {
        $stdout = fopen('php://memory', 'r+');
        $stderr = fopen('php://memory', 'r+');

        self::assertIsResource($stdout);
        self::assertIsResource($stderr);

        $exitCode = (new Console($this->root))->run(['brainfuck', ...$arguments], $stdout, $stderr);

        rewind($stdout);
        rewind($stderr);

        $out = stream_get_contents($stdout);
        $err = stream_get_contents($stderr);

        self::assertIsString($out);
        self::assertIsString($err);

        return [$exitCode, $out, $err];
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
