<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Schedule;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * A scheduled event: a cron expression plus filters and locking.
 *
 * Concrete events carry the work: a callback, a console command, a queued job
 * or a shell command.
 */
abstract class Event
{
    private string $expression = '* * * * *';

    private ?string $timezone = null;

    private ?string $description = null;

    private ?string $mutexName = null;

    private bool $withoutOverlapping = false;

    private bool $onOneServer = false;

    /** @var list<Closure(): bool> */
    private array $whenCallbacks = [];

    /** @var list<string> */
    private array $environments = [];

    protected function __construct(private readonly string $summary)
    {
    }

    public function expression(string $expression): static
    {
        // Validate eagerly so a typo fails at boot, not at midnight.
        new CronExpression($expression);

        $this->expression = $expression;

        return $this;
    }

    public function cron(string $expression): static
    {
        return $this->expression($expression);
    }

    public function everyMinute(): static
    {
        return $this->expression('* * * * *');
    }

    public function everyTwoMinutes(): static
    {
        return $this->expression('*/2 * * * *');
    }

    public function everyThreeMinutes(): static
    {
        return $this->expression('*/3 * * * *');
    }

    public function everyFourMinutes(): static
    {
        return $this->expression('*/4 * * * *');
    }

    public function everyFiveMinutes(): static
    {
        return $this->expression('*/5 * * * *');
    }

    public function everyTenMinutes(): static
    {
        return $this->expression('*/10 * * * *');
    }

    public function everyFifteenMinutes(): static
    {
        return $this->expression('*/15 * * * *');
    }

    public function everyThirtyMinutes(): static
    {
        return $this->expression('0,30 * * * *');
    }

    public function hourly(): static
    {
        return $this->expression('0 * * * *');
    }

    public function hourlyAt(int|string $offset): static
    {
        return $this->expression($this->minuteOf($offset).' * * * *');
    }

    public function everyTwoHours(): static
    {
        return $this->expression('0 */2 * * *');
    }

    public function everyThreeHours(): static
    {
        return $this->expression('0 */3 * * *');
    }

    public function everyFourHours(): static
    {
        return $this->expression('0 */4 * * *');
    }

    public function everySixHours(): static
    {
        return $this->expression('0 */6 * * *');
    }

    public function daily(): static
    {
        return $this->expression('0 0 * * *');
    }

    public function dailyAt(string $time): static
    {
        [$minute, $hour] = $this->timeParts($time);

        return $this->expression("{$minute} {$hour} * * *");
    }

    public function at(string $time): static
    {
        return $this->dailyAt($time);
    }

    public function twiceDaily(int $first = 1, int $second = 13): static
    {
        return $this->expression("0 {$first},{$second} * * *");
    }

    public function weekly(): static
    {
        return $this->expression('0 0 * * 0');
    }

    public function weeklyOn(int $dayOfWeek, string $time = '0:0'): static
    {
        [$minute, $hour] = $this->timeParts($time);

        return $this->expression("{$minute} {$hour} * * {$dayOfWeek}");
    }

    public function monthly(): static
    {
        return $this->expression('0 0 1 * *');
    }

    public function monthlyOn(int $dayOfMonth = 1, string $time = '0:0'): static
    {
        [$minute, $hour] = $this->timeParts($time);

        return $this->expression("{$minute} {$hour} {$dayOfMonth} * *");
    }

    public function twiceMonthly(int $first = 1, int $second = 16, string $time = '0:0'): static
    {
        [$minute, $hour] = $this->timeParts($time);

        return $this->expression("{$minute} {$hour} {$first},{$second} * *");
    }

    public function quarterly(): static
    {
        return $this->expression('0 0 1 1,4,7,10 *');
    }

    public function quarterlyOn(int $dayOfQuarter = 1, string $time = '0:0'): static
    {
        [$minute, $hour] = $this->timeParts($time);

        return $this->expression("{$minute} {$hour} {$dayOfQuarter} 1,4,7,10 *");
    }

    public function yearly(): static
    {
        return $this->expression('0 0 1 1 *');
    }

    public function annually(): static
    {
        return $this->yearly();
    }

    /**
     * @param  int|list<int>  $days
     */
    public function days(int|array $days): static
    {
        $list = is_int($days) ? [$days] : $days;

        if ($list === []) {
            throw new InvalidArgumentException('At least one weekday is required.');
        }

        return $this->expression('* * * * '.implode(',', $list));
    }

    public function weekdays(): static
    {
        return $this->expression('* * * * 1-5');
    }

    public function weekends(): static
    {
        return $this->expression('* * * * 0,6');
    }

    public function timezone(string $timezone): static
    {
        $this->timezone = $timezone;

        return $this;
    }

    public function description(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * A custom mutex name for the overlap lock.
     */
    public function name(string $name): static
    {
        $this->mutexName = $name;

        return $this;
    }

    /**
     * Skip a run while the previous one still holds the lock.
     *
     * The lock is an flock() held by the running process, so the operating
     * system releases it if the process exits, even after a crash.
     */
    public function withoutOverlapping(): static
    {
        $this->withoutOverlapping = true;

        return $this;
    }

    /**
     * Share one lock across servers (meaningful on a shared filesystem).
     */
    public function onOneServer(): static
    {
        $this->onOneServer = true;

        return $this;
    }

    /**
     * @param  Closure(): bool  $callback
     */
    public function when(Closure $callback): static
    {
        $this->whenCallbacks[] = $callback;

        return $this;
    }

    /**
     * @param  string|list<string>  $environments
     */
    public function environments(string|array $environments): static
    {
        $this->environments = is_string($environments) ? [$environments] : $environments;

        return $this;
    }

    public function summary(): string
    {
        return $this->description ?? $this->summary;
    }

    public function expressionString(): string
    {
        return $this->expression;
    }

    public function isDue(DateTimeInterface $now, ?string $defaultTimezone = null): bool
    {
        return (new CronExpression($this->expression))->isDue($this->inTimezone($now, $defaultTimezone));
    }

    public function nextRun(DateTimeInterface $now, ?string $defaultTimezone = null): ?DateTimeImmutable
    {
        return (new CronExpression($this->expression))->nextRun($this->inTimezone($now, $defaultTimezone));
    }

    public function runsInEnvironment(string $environment): bool
    {
        return $this->environments === [] || in_array($environment, $this->environments, true);
    }

    public function filtersPass(): bool
    {
        foreach ($this->whenCallbacks as $callback) {
            if (! $callback()) {
                return false;
            }
        }

        return true;
    }

    public function lockName(): ?string
    {
        if (! $this->withoutOverlapping && ! $this->onOneServer) {
            return null;
        }

        return $this->mutexName ?? $this->summary();
    }

    private function inTimezone(DateTimeInterface $now, ?string $defaultTimezone): DateTimeImmutable
    {
        $timezone = $this->timezone ?? $defaultTimezone ?? date_default_timezone_get();

        return DateTimeImmutable::createFromInterface($now)->setTimezone(new DateTimeZone($timezone));
    }

    private function minuteOf(int|string $offset): string
    {
        if (is_string($offset)) {
            if (preg_match('/^\d+$/', $offset) !== 1) {
                throw new InvalidArgumentException("The hourly offset [{$offset}] must be a minute between 0 and 59.");
            }

            $offset = (int) $offset;
        }

        if ($offset < 0 || $offset > 59) {
            throw new InvalidArgumentException("The hourly offset [{$offset}] must be a minute between 0 and 59.");
        }

        return (string) $offset;
    }

    /**
     * @return array{0: int, 1: int} minute and hour
     */
    private function timeParts(string $time): array
    {
        $parts = explode(':', $time);
        $hour = (int) $parts[0];
        $minute = (int) ($parts[1] ?? 0);

        if (count($parts) > 3 || $hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
            throw new InvalidArgumentException("The time [{$time}] must be HH:MM between 00:00 and 23:59.");
        }

        return [$minute, $hour];
    }
}
