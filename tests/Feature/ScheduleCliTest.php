<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Console\Application as Console;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class ScheduleCliTest extends TestCase
{
    private string $root = '';

    private string $log = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/bf-schedulecli-'.bin2hex(random_bytes(4));
        $this->log = $this->root.'/schedule.log';
        mkdir($this->root.'/config', 0777, true);
        mkdir($this->root.'/app', 0777, true);

        file_put_contents(
            $this->root.'/config/app.php',
            "<?php\n\nreturn ".var_export([
                'name' => 'Schedule CLI',
                'env' => 'testing',
                'debug' => true,
                'url' => 'https://example.test',
                'key' => 'test-key',
            ], true).";\n",
        );

        file_put_contents(
            $this->root.'/config/queue.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'sync',
                'connections' => ['sync' => ['driver' => 'sync']],
            ], true).";\n",
        );

        file_put_contents(
            $this->root.'/config/schedule.php',
            "<?php\n\nreturn ".var_export([
                'timezone' => 'UTC',
                'lock_path' => $this->root.'/locks',
            ], true).";\n",
        );

        $schedule = <<<'PHP'
<?php

declare(strict_types=1);

use Laravel\Brainfuck\Schedule\Schedule;

$schedule = new Schedule();

$schedule->call(static function (): void {
    file_put_contents(__LOG__, 'tick', FILE_APPEND);
})->everyMinute()->description('Tick');

$schedule->call(static function (): void {
    throw new RuntimeException('boom');
})->everyMinute()->description('Boom');

$schedule->command('about')->yearly()->description('About');

$schedule->job(new \Laravel\Brainfuck\Tests\Feature\CliScheduledJob(__LOG__))->yearly()->description('Queued job');

return $schedule;
PHP;

        file_put_contents(
            $this->root.'/app/schedule.php',
            str_replace('__LOG__', var_export($this->log, true), $schedule),
        );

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

    public function testScheduleListShowsTasksAndNextRuns(): void
    {
        [$code, $out, $err] = $this->runCli(['schedule:list']);

        self::assertSame(0, $code);
        self::assertSame('', $err);
        self::assertStringContainsString('Tick', $out);
        self::assertStringContainsString('Boom', $out);
        self::assertStringContainsString('Next due', $out);
        self::assertStringContainsString('* * * * *', $out);
    }

    public function testScheduleRunRunsDueTasksAndReportsFailures(): void
    {
        [$code, $out, $err] = $this->runCli(['schedule:run']);

        self::assertSame(1, $code, 'A failing task must make the run fail.');
        self::assertStringContainsString('Ran: Tick', $out);
        self::assertStringContainsString('Failed: Boom', $err);
        self::assertStringContainsString('RuntimeException: boom', $err);
        self::assertStringContainsString('tick', (string) file_get_contents($this->log));
    }

    public function testScheduleTestRunsOneTaskWhateverItsExpression(): void
    {
        [$code, $out] = $this->runCli(['schedule:test', '1']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Ran: Tick', $out);
        self::assertSame('tick', file_get_contents($this->log));

        [$code, $out] = $this->runCli(['schedule:test', '3']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Ran: About', $out);
        self::assertStringContainsString('Database driver', $out);

        [$code, $out] = $this->runCli(['schedule:test', '4']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Dispatched', $out);
        self::assertStringContainsString('tick', (string) file_get_contents($this->log));

        [$code, , $err] = $this->runCli(['schedule:test', '99']);

        self::assertSame(1, $code);
        self::assertStringContainsString('No scheduled task with number [99].', $err);

        [$code, , $err] = $this->runCli(['schedule:test']);

        self::assertSame(1, $code);
        self::assertStringContainsString('Usage:', $err);
    }

    public function testScheduleWorkRunsBoundedCycles(): void
    {
        [$code, $out] = $this->runCli(['schedule:work', '--max-cycles=1']);

        self::assertSame(1, $code, 'The failing task keeps the exit code at one.');
        self::assertStringContainsString('Schedule worker started (timezone UTC).', $out);
        self::assertStringContainsString('Ran: Tick', $out);
        self::assertSame('tick', file_get_contents($this->log));

        [$code, $out] = $this->runCli(['schedule:work', '--max-cycles=2', '--interval=1']);

        self::assertSame(1, $code);
        self::assertSame('tickticktick', file_get_contents($this->log));

        [$code, $out] = $this->runCli(['schedule:work', '--max-cycles=3', '--interval=1']);

        self::assertSame(1, $code);
        self::assertSame('ticktickticktickticktick', file_get_contents($this->log));
    }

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

final class CliScheduledJob implements \Laravel\Brainfuck\Queue\Job
{
    public function __construct(private readonly string $log)
    {
    }

    public function handle(): void
    {
        file_put_contents($this->log, 'tick', FILE_APPEND);
    }
}
