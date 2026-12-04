<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Console\Application as Console;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Queue\HasMaxTries;
use Laravel\Brainfuck\Queue\Job;
use Laravel\Brainfuck\Queue\QueueManager;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class QueueCliTest extends TestCase
{
    private string $root = '';

    private string $log = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/bf-queuecli-'.bin2hex(random_bytes(4));
        $this->log = $this->root.'/jobs.log';
        mkdir($this->root.'/config', 0777, true);
        mkdir($this->root.'/database', 0777, true);

        file_put_contents(
            $this->root.'/config/app.php',
            "<?php\n\nreturn ".var_export([
                'name' => 'Queue CLI',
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

        file_put_contents(
            $this->root.'/config/queue.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'database',
                'connections' => [
                    'sync' => ['driver' => 'sync'],
                    'database' => ['driver' => 'database', 'table' => 'jobs', 'retry_after' => 90],
                ],
            ], true).";\n",
        );

        file_put_contents(
            $this->root.'/config/cache.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'array',
                'stores' => ['array' => ['driver' => 'array']],
                'prefix' => '',
            ], true).";\n",
        );

        new Application($this->root);

        app()->db()->schema()->create('jobs', function (Blueprint $table): void {
            $table->string('id', 36);
            $table->primary('id');
            $table->string('queue')->index();
            $table->text('payload');
            $table->integer('attempts')->default(0);
            $table->integer('available_at');
            $table->integer('reserved_at')->nullable();
            $table->integer('created_at');
            $table->index(['queue', 'available_at']);
        });

        app()->db()->schema()->create('failed_jobs', function (Blueprint $table): void {
            $table->string('id', 36);
            $table->primary('id');
            $table->string('queue')->index();
            $table->text('payload');
            $table->text('exception');
            $table->integer('failed_at')->index();
        });
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();
        Env::reset();

        $this->deleteDirectory($this->root);
    }

    public function testTheWorkerProcessesJobsAndReportsThem(): void
    {
        $manager = $this->manager();
        $manager->push(new CliRecordingJob($this->log, 'worked'));

        [$code, $out, $err] = $this->runCli(['queue:work', '--stop-when-empty', '--memory=0']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Queue worker: connection [database], queue [default]', $out);
        self::assertStringContainsString('Processed: '.CliRecordingJob::class.' (attempt 1).', $out);
        self::assertStringContainsString('Processed 1 job(s).', $out);
        self::assertSame('worked', file_get_contents($this->log));
        self::assertSame(0, $manager->size());
        self::assertSame('', $err);

        [$code, $out] = $this->runCli(['queue:work', '--once', '--memory=0']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Processed 0 job(s).', $out);
    }

    public function testFailedJobsCanBeListedRetriedAndFlushed(): void
    {
        $manager = $this->manager();
        $manager->push(new CliFailingJob());

        [$code, $out, $err] = $this->runCli(['queue:work', '--once', '--memory=0']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Failed: '.CliFailingJob::class, $err);

        $failed = $manager->failed()->all();
        self::assertCount(1, $failed);

        [$code, $out] = $this->runCli(['queue:failed']);

        self::assertSame(0, $code);
        self::assertStringContainsString((string) $failed[0]->getKey(), $out);
        self::assertStringContainsString(CliFailingJob::class, $out);
        self::assertStringContainsString('Simulated CLI failure.', $out);

        [$code, $out] = $this->runCli(['queue:retry', (string) $failed[0]->getKey()]);

        self::assertSame(0, $code);
        self::assertStringContainsString('Retried', $out);
        self::assertSame(0, $manager->failed()->count());
        self::assertSame(1, $manager->size());

        [$code, $out] = $this->runCli(['queue:clear', '--queue=default']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Cleared 1 job(s) from the [default] queue.', $out);
        self::assertSame(0, $manager->size());

        [$code, $out] = $this->runCli(['queue:failed']);

        self::assertSame(0, $code);
        self::assertStringContainsString('No failed jobs.', $out);

        $manager->push(new CliFailingJob());
        $this->runCli(['queue:work', '--once', '--memory=0']);
        self::assertSame(1, $manager->failed()->count());

        [$code, $out] = $this->runCli(['queue:flush']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Flushed 1 failed job(s).', $out);
        self::assertSame(0, $manager->failed()->count());
    }

    public function testRetryAllAndRejectsUnknownOrMissingIds(): void
    {
        $manager = $this->manager();
        $manager->push(new CliFailingJob());
        $manager->push(new CliFailingJob());

        $this->runCli(['queue:work', '--stop-when-empty', '--memory=0']);
        self::assertSame(2, $manager->failed()->count());

        [$code, $out] = $this->runCli(['queue:retry', '--all']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Retried 2 failed job(s).', $out);
        self::assertSame(2, $manager->size());

        [$code, , $err] = $this->runCli(['queue:retry', 'missing']);

        self::assertSame(1, $code);
        self::assertStringContainsString('No failed job matches [missing].', $err);

        [$code, , $err] = $this->runCli(['queue:retry']);

        self::assertSame(1, $code);
        self::assertStringContainsString('Usage:', $err);
    }

    public function testRestartHelpAndVersion(): void
    {
        [$code, $out] = $this->runCli(['queue:restart']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Broadcast the queue restart signal', $out);

        [$code, $out] = $this->runCli(['help']);

        self::assertSame(0, $code);
        self::assertStringContainsString('queue:work', $out);
        self::assertStringContainsString('--stop-when-empty', $out);

        [$code, $out] = $this->runCli(['--version']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Laravel Brainfuck '.Console::VERSION, $out);
    }

    private function manager(): QueueManager
    {
        $manager = app(QueueManager::class);
        self::assertInstanceOf(QueueManager::class, $manager);

        return $manager;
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

        $items = scandir($path) ?: [];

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

final class CliRecordingJob implements Job
{
    public function __construct(
        private readonly string $log,
        private readonly string $value,
    ) {
    }

    public function handle(): void
    {
        file_put_contents($this->log, $this->value, FILE_APPEND);
    }
}

final class CliFailingJob implements Job, HasMaxTries
{
    public function handle(): void
    {
        throw new \RuntimeException('Simulated CLI failure.');
    }

    public function maxTries(): int
    {
        return 1;
    }
}
