<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Console\Application as Console;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class GeneratorTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/bf-gen-'.bin2hex(random_bytes(4));
        mkdir($this->root, 0777, true);
        new Application($this->root);
    }

    protected function tearDown(): void
    {
        Facade::flush();
        Application::flush();

        if ($this->root !== '') {
            $this->deleteDirectory($this->root);
        }
    }

    public function testMakeModelWritesAWorkingModel(): void
    {
        [$code, $output] = $this->runCli(['make:model', 'BlogPost']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Created Model', $output);

        $path = $this->root.'/app/Models/BlogPost.php';
        self::assertFileExists($path);

        $contents = (string) file_get_contents($path);
        self::assertStringContainsString('final class BlogPost extends Model', $contents);
        self::assertStringContainsString("protected string \$table = 'blog_posts';", $contents);

        require_once $path;
        self::assertTrue(class_exists('App\\Models\\BlogPost'));
    }

    public function testMakeModelRefusesToOverwrite(): void
    {
        self::assertSame(0, $this->runCli(['make:model', 'Post'])[0]);

        [$code, , $error] = $this->runCli(['make:model', 'Post']);

        self::assertSame(1, $code);
        self::assertStringContainsString('already exists', $error);
    }

    public function testMakeMigrationParsesCreateTableNames(): void
    {
        [$code, $output] = $this->runCli(['make:migration', 'create_posts_table']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Created Migration', $output);

        $files = glob($this->root.'/database/migrations/*_create_posts_table.php');
        self::assertIsArray($files);
        self::assertCount(1, $files);

        $contents = (string) file_get_contents($files[0]);
        self::assertStringContainsString("\$schema->create('posts'", $contents);
        self::assertStringContainsString("\$schema->dropIfExists('posts')", $contents);
        self::assertStringContainsString('public function up(Builder $schema): void', $contents);
    }

    public function testMakeMigrationWithoutCreatePatternStillGeneratesAFile(): void
    {
        [$code] = $this->runCli(['make:migration', 'add_slug_to_posts']);

        self::assertSame(0, $code);

        $files = glob($this->root.'/database/migrations/*_add_slug_to_posts.php');
        self::assertIsArray($files);
        self::assertCount(1, $files);
        self::assertStringContainsString('add_slug_to_posts', (string) file_get_contents($files[0]));
    }

    public function testHelpListsDatabaseCommands(): void
    {
        [$code, $output] = $this->runCli(['help']);

        self::assertSame(0, $code);
        self::assertStringContainsString('migrate', $output);
        self::assertStringContainsString('db:seed', $output);
        self::assertStringContainsString('make:model', $output);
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
        $items = scandir($path);

        if ($items === false) {
            return;
        }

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
