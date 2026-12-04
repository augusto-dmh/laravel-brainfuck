<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

use Closure;
use Throwable;

/**
 * Pops jobs, runs them under a timeout and records terminal failures.
 *
 * The worker keeps running after a failed attempt: it releases the job with a
 * growing backoff or, once the attempts are exhausted, records it in the
 * failed-jobs table and calls the job's failure hook.
 */
final class Worker
{
    public const EXIT_SUCCESS = 0;

    public const EXIT_ERROR = 1;

    public const EXIT_MEMORY = 12;

    /**
     * Seconds an overrunning job gets to unwind before the process exits. A job
     * that swallows the timeout exception would otherwise keep the worker busy.
     */
    private const HARD_KILL_DELAY = 10;

    private readonly Alarm $alarm;

    /** @var null|Closure(string, QueueJob, Throwable|null): void */
    private readonly ?Closure $reporter;

    private bool $shouldStop = false;

    private bool $memoryExceeded = false;

    private bool $signalsInstalled = false;

    /**
     * @param  null|Closure(string, QueueJob, Throwable|null): void  $reporter
     */
    public function __construct(
        private readonly QueueManager $queue,
        private readonly FailedJobRepository $failed,
        private readonly int $backoff = 1,
        ?Alarm $alarm = null,
        private readonly ?RestartSignal $restart = null,
        ?Closure $reporter = null,
    ) {
        if ($alarm === null) {
            $pcntl = new PcntlAlarm();
            $alarm = $pcntl->available() ? $pcntl : new NullAlarm();
        }

        $this->alarm = $alarm;
        $this->reporter = $reporter;
    }

    /**
     * Process jobs until a stop condition is met.
     *
     * @param  int  $maxJobs  Stop after this many jobs; 0 means no limit.
     * @param  int  $sleep  Seconds to wait when the queue is empty.
     * @param  int  $maxTries  Override the payload maxTries when greater than 0.
     * @param  int  $timeout  Default job timeout in seconds; 0 disables it.
     * @param  int  $memory  Memory limit in megabytes; 0 disables it.
     * @return int Number of jobs attempted.
     */
    public function work(
        ?string $queue = null,
        int $maxJobs = 0,
        int $sleep = 0,
        int $maxTries = 0,
        bool $stopWhenEmpty = false,
        int $timeout = 0,
        int $memory = 0,
    ): int {
        $processed = 0;
        $this->installSignals();

        try {
            while (true) {
                if ($this->shouldStop || $this->restartRequested()) {
                    break;
                }

                if ($maxJobs > 0 && $processed >= $maxJobs) {
                    break;
                }

                $job = $this->queue->pop($queue);

                if ($job === null) {
                    if ($stopWhenEmpty || $maxJobs > 0) {
                        break;
                    }

                    $this->wait($sleep);
                    continue;
                }

                $processed++;

                $this->runJob($job, $maxTries, $timeout);

                if ($memory > 0 && $this->memoryUsage() >= $memory) {
                    $this->memoryExceeded = true;
                    $this->report('memory', $job, null);
                    break;
                }
            }
        } finally {
            $this->restoreSignals();
        }

        return $processed;
    }

    /**
     * Ask the loop to stop after the current job, as a signal handler would.
     */
    public function stop(): void
    {
        $this->shouldStop = true;
    }

    public function shouldStop(): bool
    {
        return $this->shouldStop;
    }

    public function stoppedForMemory(): bool
    {
        return $this->memoryExceeded;
    }

    public function alarm(): Alarm
    {
        return $this->alarm;
    }

    private function runJob(QueueJob $job, int $maxTries, int $timeout): void
    {
        $limit = $job->timeout() > 0 ? $job->timeout() : $timeout;

        try {
            $this->fire($job, $limit);
            $this->queue->delete($job);
            $this->report('processed', $job, null);
        } catch (Throwable $exception) {
            $tries = $maxTries > 0 ? $maxTries : $job->maxTries();

            if ($job->attempts() >= $tries) {
                $this->failed->record($job, $exception);
                $this->queue->delete($job);
                $this->callFailureHook($job, $exception);
                $this->report('failed', $job, $exception);

                return;
            }

            $this->queue->release($job, $this->backoff * max(1, $job->attempts()));
            $this->report($exception instanceof TimeoutException ? 'timeout' : 'released', $job, $exception);
        }
    }

    private function fire(QueueJob $job, int $timeout): void
    {
        $started = microtime(true);
        $armed = false;

        if ($timeout > 0 && $this->alarm->available()) {
            $this->alarm->arm($timeout, function () use ($job): void {
                $this->alarm->arm(self::HARD_KILL_DELAY, static function (): void {
                    exit(self::EXIT_ERROR);
                });

                throw new TimeoutException(sprintf(
                    'The job [%s] timed out after %d second(s).',
                    $job->displayName(),
                    $job->timeout(),
                ));
            });
            $armed = true;
        }

        try {
            $job->fire();
        } finally {
            if ($armed) {
                $this->alarm->disarm();
            }
        }

        if ($timeout > 0 && ! $this->alarm->available() && microtime(true) - $started > $timeout) {
            throw new TimeoutException(sprintf(
                'The job [%s] ran for %.1f second(s), over its %d second timeout. The pcntl extension enables hard timeouts.',
                $job->displayName(),
                microtime(true) - $started,
                $timeout,
            ));
        }
    }

    private function callFailureHook(QueueJob $job, Throwable $exception): void
    {
        try {
            $instance = JobPayload::restore($job->payload());
        } catch (Throwable) {
            return;
        }

        if (! $instance instanceof HandlesFailures) {
            return;
        }

        try {
            $instance->failed($exception);
        } catch (Throwable $hookException) {
            $this->report('error', $job, $hookException);
        }
    }

    private function restartRequested(): bool
    {
        return $this->restart !== null && $this->restart->requested();
    }

    private function wait(int $sleep): void
    {
        if ($sleep <= 0) {
            usleep(200_000);

            return;
        }

        // sleep() returns early when a signal interrupts it.
        sleep($sleep);
    }

    private function memoryUsage(): int
    {
        return intdiv(memory_get_usage(true), 1024 * 1024);
    }

    private function report(string $status, QueueJob $job, ?Throwable $exception): void
    {
        if ($this->reporter !== null) {
            ($this->reporter)($status, $job, $exception);
        }
    }

    private function installSignals(): void
    {
        if ($this->signalsInstalled || ! function_exists('pcntl_signal') || ! function_exists('pcntl_async_signals')) {
            return;
        }

        pcntl_async_signals(true);

        $stop = function (): void {
            $this->shouldStop = true;
        };

        pcntl_signal(SIGTERM, $stop);
        pcntl_signal(SIGINT, $stop);
        pcntl_signal(SIGQUIT, $stop);

        $this->signalsInstalled = true;
    }

    private function restoreSignals(): void
    {
        if (! $this->signalsInstalled) {
            return;
        }

        pcntl_signal(SIGTERM, SIG_DFL);
        pcntl_signal(SIGINT, SIG_DFL);
        pcntl_signal(SIGQUIT, SIG_DFL);

        $this->signalsInstalled = false;
    }
}
