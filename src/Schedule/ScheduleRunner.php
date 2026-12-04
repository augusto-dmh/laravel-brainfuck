<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Schedule;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Laravel\Brainfuck\Config\Repository;
use Laravel\Brainfuck\Console\Application as Console;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Queue\QueueManager;
use Laravel\Brainfuck\Support\FileLock;
use Throwable;

/**
 * Runs the events of a schedule that are due right now.
 *
 * Events with a lock are skipped while a previous run still holds it. Every
 * failure is captured in a TaskResult instead of escaping the loop, so one bad
 * task cannot stop the others.
 */
final class ScheduleRunner
{
    private readonly string $lockDirectory;

    private readonly ?string $timezone;

    public function __construct(
        private readonly Application $application,
        ?string $lockDirectory = null,
        ?string $timezone = null,
    ) {
        $config = $application->config();

        $this->lockDirectory = $lockDirectory
            ?? $this->configString($config, 'schedule.lock_path')
            ?? $application->basePath('storage/framework/locks');

        $this->timezone = $timezone ?? $this->configString($config, 'schedule.timezone');
    }

    /**
     * @return list<TaskResult>
     */
    public function run(Schedule $schedule, ?DateTimeInterface $now = null): array
    {
        $now ??= new DateTimeImmutable('now');
        $environment = $this->application->environment();
        $results = [];

        foreach ($schedule->events() as $event) {
            if (! $event->isDue($now, $this->timezone)) {
                continue;
            }

            if (! $event->runsInEnvironment($environment)) {
                continue;
            }

            if (! $event->filtersPass()) {
                continue;
            }

            $lockName = $event->lockName();
            $lock = $lockName === null ? null : FileLock::acquire($this->lockPath($lockName));

            if ($lockName !== null && $lock === null) {
                $results[] = TaskResult::skipped($event->summary(), 'The previous run still holds the lock.');

                continue;
            }

            try {
                $results[] = $this->execute($event);
            } finally {
                $lock?->release();
            }
        }

        return $results;
    }

    /**
     * Run one event regardless of its expression, filters and locks.
     */
    public function runNow(Event $event): TaskResult
    {
        return $this->execute($event);
    }

    public function timezone(): ?string
    {
        return $this->timezone;
    }

    private function execute(Event $event): TaskResult
    {
        $started = microtime(true);

        if ($event instanceof CallbackEvent) {
            [$exitCode, $output] = $this->capture($event->callback());
        } elseif ($event instanceof CommandEvent) {
            [$exitCode, $output] = $this->runCommand($event);
        } elseif ($event instanceof JobEvent) {
            $this->queue()->push($event->job(), $event->queue());
            $exitCode = 0;
            $output = 'Dispatched '.$event->job()::class.'.';
        } elseif ($event instanceof ExecEvent) {
            [$exitCode, $output] = $this->runShell($event->command());
        } else {
            throw new ScheduleException('Unsupported scheduled event ['.$event::class.'].');
        }

        return TaskResult::ran($event->summary(), $exitCode, $output, microtime(true) - $started);
    }

    /**
     * @param  Closure(): mixed  $callback
     * @return array{0: int, 1: string}
     */
    private function capture(Closure $callback): array
    {
        ob_start();

        try {
            $callback();
            $exitCode = 0;
            $error = '';
        } catch (Throwable $exception) {
            $exitCode = 1;
            $error = $exception::class.': '.$exception->getMessage();
        }

        $output = (string) ob_get_clean();

        if ($error !== '') {
            $output = $output === '' ? $error : $output.' '.$error;
        }

        return [$exitCode, trim($output)];
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function runCommand(CommandEvent $event): array
    {
        $stdout = fopen('php://memory', 'r+');
        $stderr = fopen('php://memory', 'r+');

        if ($stdout === false || $stderr === false) {
            throw new ScheduleException('Unable to capture the output of a scheduled command.');
        }

        $console = new Console($this->application->basePath());
        $exitCode = $console->run(['brainfuck', ...$event->arguments()], $stdout, $stderr);

        rewind($stdout);
        rewind($stderr);

        $output = trim((string) stream_get_contents($stdout).' '.(string) stream_get_contents($stderr));

        fclose($stdout);
        fclose($stderr);

        return [$exitCode, $output];
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function runShell(string $command): array
    {
        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes);

        if (! is_resource($process)) {
            return [1, 'Unable to start the shell command.'];
        }

        $output = (string) stream_get_contents($pipes[1]).(string) stream_get_contents($pipes[2]);

        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), trim($output)];
    }

    private function lockPath(string $name): string
    {
        return $this->lockDirectory.'/'.sha1($name).'.lock';
    }

    private function queue(): QueueManager
    {
        $manager = $this->application->make(QueueManager::class);

        if (! $manager instanceof QueueManager) {
            throw new ScheduleException('The queue manager could not be resolved.');
        }

        return $manager;
    }

    private function configString(Repository $config, string $key): ?string
    {
        $value = $config->get($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
