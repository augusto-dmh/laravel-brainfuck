<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Queue\Job;
use Laravel\Brainfuck\Schedule\CronExpression;
use Laravel\Brainfuck\Schedule\Schedule;
use Laravel\Brainfuck\Schedule\ScheduleRunner;
use Laravel\Brainfuck\Schedule\TaskResult;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Support\FileLock;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ScheduleTest extends TestCase
{
    private string $basePath = '';

    private string $log = '';

    private Application $app;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-schedule-'.bin2hex(random_bytes(4));
        $this->log = $this->basePath.'/schedule.log';
        mkdir($this->basePath.'/config', 0777, true);

        file_put_contents(
            $this->basePath.'/config/app.php',
            "<?php\n\nreturn ".var_export([
                'name' => 'Schedule Test',
                'env' => 'testing',
                'debug' => true,
                'url' => 'https://example.test',
                'key' => 'test-key',
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/queue.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'sync',
                'connections' => ['sync' => ['driver' => 'sync']],
            ], true).";\n",
        );

        $this->app = new Application($this->basePath);
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();

        $this->deleteDirectory($this->basePath);
    }

    public function testCronExpressionsMatchTheExpectedMinutes(): void
    {
        $everyMinute = new CronExpression('* * * * *');
        self::assertTrue($everyMinute->isDue($this->at('2026-12-04 10:05:00')));

        $nine = new CronExpression('0 9 * * *');
        self::assertTrue($nine->isDue($this->at('2026-12-04 09:00:00')));
        self::assertFalse($nine->isDue($this->at('2026-12-04 09:01:00')));
        self::assertFalse($nine->isDue($this->at('2026-12-04 10:00:00')));

        $fifteen = new CronExpression('*/15 * * * *');
        foreach ([0, 15, 30, 45] as $minute) {
            self::assertTrue($fifteen->isDue($this->at(sprintf('2026-12-04 10:%02d:00', $minute))));
        }
        self::assertFalse($fifteen->isDue($this->at('2026-12-04 10:16:00')));

        $range = new CronExpression('10-20/5 * * * *');
        self::assertTrue($range->isDue($this->at('2026-12-04 10:10:00')));
        self::assertTrue($range->isDue($this->at('2026-12-04 10:15:00')));
        self::assertTrue($range->isDue($this->at('2026-12-04 10:20:00')));
        self::assertFalse($range->isDue($this->at('2026-12-04 10:16:00')));
        self::assertFalse($range->isDue($this->at('2026-12-04 10:25:00')));
    }

    public function testWeekdaysMonthsAndNamesAreUnderstood(): void
    {
        $weekdays = new CronExpression('0 0 * * 1-5');
        self::assertTrue($weekdays->isDue($this->at('2026-12-04 00:00:00')), 'Friday is a weekday.');
        self::assertFalse($weekdays->isDue($this->at('2026-12-05 00:00:00')), 'Saturday is not.');

        $named = new CronExpression('0 0 * * MON');
        self::assertTrue($named->isDue($this->at('2026-12-07 00:00:00')));
        self::assertFalse($named->isDue($this->at('2026-12-08 00:00:00')));

        $july = new CronExpression('30 14 1 JUL *');
        self::assertTrue($july->isDue($this->at('2026-07-01 14:30:00')));
        self::assertFalse($july->isDue($this->at('2026-08-01 14:30:00')));

        $sundayAsSeven = new CronExpression('0 0 * * 7');
        self::assertTrue($sundayAsSeven->isDue($this->at('2026-12-06 00:00:00')));
    }

    public function testTheDayOfMonthAndWeekdayUseTheCronOrRule(): void
    {
        $thirteenthOrFriday = new CronExpression('0 0 13 * 5');

        self::assertTrue($thirteenthOrFriday->isDue($this->at('2026-12-04 00:00:00')), 'A Friday matches.');
        self::assertTrue($thirteenthOrFriday->isDue($this->at('2026-12-13 00:00:00')), 'The 13th matches.');
        self::assertFalse($thirteenthOrFriday->isDue($this->at('2026-12-08 00:00:00')), 'A Tuesday that is not the 13th does not.');
    }

    public function testInvalidExpressionsAreRejected(): void
    {
        foreach (['bad', '* * *', '60 * * * *', '* 24 * * *', '* * 32 * *', '* * * 13 *', '* * * * 8', '*/0 * * * *'] as $expression) {
            try {
                new CronExpression($expression);
                self::fail("The expression [{$expression}] should have been rejected.");
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testNextRunFindsTheFollowingMatch(): void
    {
        self::assertSame(
            '2026-12-04 10:15:00',
            (new CronExpression('*/15 * * * *'))->nextRun($this->at('2026-12-04 10:07:30'))?->format('Y-m-d H:i:s'),
        );

        self::assertSame(
            '2026-12-05 09:00:00',
            (new CronExpression('0 9 * * *'))->nextRun($this->at('2026-12-04 10:00:00'))?->format('Y-m-d H:i:s'),
        );

        self::assertSame(
            '2027-01-01 00:00:00',
            (new CronExpression('0 0 1 1 *'))->nextRun($this->at('2026-12-04 10:00:00'))?->format('Y-m-d H:i:s'),
        );
    }

    public function testEventShorthandsBuildTheRightExpressions(): void
    {
        $schedule = new Schedule();

        self::assertSame('*/5 * * * *', $schedule->call(static fn (): null => null)->everyFiveMinutes()->expressionString());
        self::assertSame('30 13 * * *', $schedule->call(static fn (): null => null)->dailyAt('13:30')->expressionString());
        self::assertSame('0 8 * * 1', $schedule->call(static fn (): null => null)->weeklyOn(1, '8:00')->expressionString());
        self::assertSame('0 15 4 * *', $schedule->call(static fn (): null => null)->monthlyOn(4, '15:00')->expressionString());
        self::assertSame('15 * * * *', $schedule->call(static fn (): null => null)->hourlyAt(15)->expressionString());
        self::assertSame('* * * * 1-5', $schedule->call(static fn (): null => null)->weekdays()->expressionString());
        self::assertSame('* * * * 0,6', $schedule->call(static fn (): null => null)->weekends()->expressionString());
        self::assertSame('0 0 1 1,4,7,10 *', $schedule->call(static fn (): null => null)->quarterly()->expressionString());
        self::assertSame('0 0 * * 0', $schedule->call(static fn (): null => null)->weekly()->expressionString());
        self::assertSame('0 0 1 1 *', $schedule->call(static fn (): null => null)->yearly()->expressionString());

        $this->expectException(InvalidArgumentException::class);
        $schedule->call(static fn (): null => null)->dailyAt('25:00');
    }

    public function testTheRunnerRunsDueCallbacksAndSkipsTheRest(): void
    {
        $schedule = new Schedule();
        $schedule->call(function (): void {
            file_put_contents($this->log, 'due', FILE_APPEND);
        })->everyMinute()->description('Due task');

        $schedule->call(function (): void {
            file_put_contents($this->log, 'later', FILE_APPEND);
        })->dailyAt('09:00')->description('Later task');

        $results = $this->runner()->run($schedule, $this->at('2026-12-04 10:00:00'));

        self::assertCount(1, $results);
        self::assertSame(TaskResult::STATUS_RAN, $results[0]->status);
        self::assertSame('Due task', $results[0]->description);
        self::assertSame('due', file_get_contents($this->log));
    }

    public function testFiltersEnvironmentsAndTimezones(): void
    {
        $schedule = new Schedule();
        $schedule->call(function (): void {
            file_put_contents($this->log, 'never', FILE_APPEND);
        })->everyMinute()->when(static fn (): bool => false);

        $schedule->call(function (): void {
            file_put_contents($this->log, 'production', FILE_APPEND);
        })->everyMinute()->environments('production');

        self::assertSame([], $this->runner()->run($schedule, $this->at('2026-12-04 10:00:00')));
        self::assertFileDoesNotExist($this->log);

        $utc = new Schedule();
        $event = $utc->call(function (): void {
            file_put_contents($this->log, 'utc', FILE_APPEND);
        })->expression('0 13 * * *')->timezone('UTC');

        self::assertTrue($event->isDue(
            new DateTimeImmutable('2026-12-04 10:00:00', new DateTimeZone('America/Sao_Paulo')),
        ));
    }

    public function testLocksSkipOverlappingRunsUntilReleased(): void
    {
        $schedule = new Schedule();
        $event = $schedule->call(function (): void {
            file_put_contents($this->log, 'locked', FILE_APPEND);
        })->everyMinute()->withoutOverlapping()->description('Locked task');

        $name = $event->lockName();
        self::assertIsString($name);

        $lock = FileLock::acquire($this->lockPath($name));
        self::assertInstanceOf(FileLock::class, $lock);

        $results = $this->runner()->run($schedule, $this->at('2026-12-04 10:00:00'));

        self::assertCount(1, $results);
        self::assertSame(TaskResult::STATUS_SKIPPED, $results[0]->status);
        self::assertFileDoesNotExist($this->log);

        $lock->release();

        $results = $this->runner()->run($schedule, $this->at('2026-12-04 10:00:00'));

        self::assertSame(TaskResult::STATUS_RAN, $results[0]->status);
        self::assertSame('locked', file_get_contents($this->log));
    }

    public function testJobEventsArePushedOntoTheQueue(): void
    {
        $schedule = new Schedule();
        $schedule->job(new ScheduleRecordingJob($this->log));

        $results = $this->runner()->run($schedule, $this->at('2026-12-04 10:00:00'));

        self::assertSame(TaskResult::STATUS_RAN, $results[0]->status);
        self::assertStringContainsString('Dispatched', $results[0]->output);
        self::assertSame('job', file_get_contents($this->log), 'The sync queue runs the job immediately.');
    }

    public function testCommandEventsRunInProcessAndCaptureOutput(): void
    {
        $schedule = new Schedule();
        $schedule->command('about')->description('About');

        $results = $this->runner()->run($schedule, $this->at('2026-12-04 10:00:00'));

        self::assertSame(TaskResult::STATUS_RAN, $results[0]->status);
        self::assertStringContainsString('Database driver', $results[0]->output);

        $failing = new Schedule();
        $failing->command('nope')->description('Unknown command');

        $failed = $this->runner()->run($failing, $this->at('2026-12-04 10:00:00'));
        self::assertSame(TaskResult::STATUS_FAILED, $failed[0]->status);
        self::assertSame(1, $failed[0]->exitCode);
    }

    public function testShellEventsCaptureOutputAndExitCodes(): void
    {
        $schedule = new Schedule();
        $schedule->exec('php -r "echo 42;"');

        $results = $this->runner()->run($schedule, $this->at('2026-12-04 10:00:00'));

        self::assertSame(TaskResult::STATUS_RAN, $results[0]->status);
        self::assertSame('42', $results[0]->output);

        $failing = new Schedule();
        $failing->exec('php -r "exit(3);"');

        $failed = $this->runner()->run($failing, $this->at('2026-12-04 10:00:00'));
        self::assertSame(TaskResult::STATUS_FAILED, $failed[0]->status);
        self::assertSame(3, $failed[0]->exitCode);
    }

    public function testCallbacksThatThrowBecomeFailures(): void
    {
        $schedule = new Schedule();
        $schedule->call(static function (): void {
            throw new RuntimeException('Scheduled boom.');
        });

        $results = $this->runner()->run($schedule, $this->at('2026-12-04 10:00:00'));

        self::assertSame(TaskResult::STATUS_FAILED, $results[0]->status);
        self::assertStringContainsString('Scheduled boom.', $results[0]->output);
    }

    public function testRunNowIgnoresTheExpression(): void
    {
        $schedule = new Schedule();
        $event = $schedule->call(function (): void {
            file_put_contents($this->log, 'manual', FILE_APPEND);
        })->yearly();

        $result = $this->runner()->runNow($event);

        self::assertTrue($result->succeeded());
        self::assertSame('manual', file_get_contents($this->log));
    }

    private function runner(): ScheduleRunner
    {
        return new ScheduleRunner($this->app, $this->basePath.'/locks');
    }

    private function lockPath(string $name): string
    {
        return $this->basePath.'/locks/'.sha1($name).'.lock';
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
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

final class ScheduleRecordingJob implements Job
{
    public function __construct(private readonly string $log)
    {
    }

    public function handle(): void
    {
        file_put_contents($this->log, 'job', FILE_APPEND);
    }
}
