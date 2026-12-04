<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use App\Models\Post;
use Laravel\Brainfuck\Console\Application as Console;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class DatabaseCliTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/bf-dbcli-'.bin2hex(random_bytes(4));
        mkdir($this->root.'/config', 0777, true);
        mkdir($this->root.'/database/migrations', 0777, true);

        $database = $this->root.'/database/database.sqlite';

        file_put_contents(
            $this->root.'/config/database.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => ['driver' => 'sqlite', 'database' => $database],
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

        if ($this->root !== '') {
            $this->deleteDirectory($this->root);
        }
    }

    public function testMigrateSeedStatusAndRollback(): void
    {
        [$code, $output] = $this->runCli(['migrate']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Ran 7 migration(s).', $output);
        self::assertFileExists($this->root.'/database/database.sqlite');

        $tables = app()->db()->connection()->tables();
        self::assertContains('posts', $tables);
        self::assertContains('comments', $tables);
        self::assertContains('users', $tables);
        self::assertContains('cache', $tables);
        self::assertContains('password_reset_tokens', $tables);
        self::assertContains('email_verification_tokens', $tables);
        self::assertContains('notifications', $tables);
        self::assertContains('jobs', $tables);
        self::assertContains('failed_jobs', $tables);
        self::assertContains('workflow_executions', $tables);
        self::assertContains('migrations', $tables);

        [$code, $output] = $this->runCli(['db:seed']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Seeded:', $output);
        self::assertSame(2, Post::query()->count());

        [$code, $output] = $this->runCli(['migrate:status']);

        self::assertSame(0, $code);
        self::assertStringContainsString('create_posts_table', $output);
        self::assertStringContainsString('Ran', $output);

        [$code, $output] = $this->runCli(['about']);

        self::assertSame(0, $code);
        self::assertStringContainsString('sqlite', $output);
        self::assertStringContainsString('Database driver', $output);

        [$code, $output] = $this->runCli(['migrate:rollback']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Rolled back:', $output);
        self::assertNotContains('posts', app()->db()->connection()->tables());
    }

    public function testMigrateFreshWithSeed(): void
    {
        $this->runCli(['migrate']);
        $this->runCli(['db:seed']);

        self::assertSame(2, Post::query()->count());

        [$code, $output] = $this->runCli(['migrate:fresh', '--seed']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Dropped every table', $output);
        self::assertStringContainsString('Seeded:', $output);
        self::assertSame(2, Post::query()->count());
    }

    public function testSecondMigrateReportsNothingToDo(): void
    {
        $this->runCli(['migrate']);

        [$code, $output] = $this->runCli(['migrate']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Nothing to migrate', $output);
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

        if ($exitCode !== 0) {
            self::fail('CLI failed: '.$err);
        }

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
