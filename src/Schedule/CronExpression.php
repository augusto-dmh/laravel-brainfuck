<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Schedule;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * A five-field cron expression: minute, hour, day of month, month, weekday.
 *
 * Supports *, lists, ranges, steps and month/weekday names. When both the day
 * of month and the weekday are restricted, either may match, as in Vixie cron.
 */
final class CronExpression
{
    /** @var array<string, int> */
    private const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    /** @var array<string, int> */
    private const WEEKDAYS = [
        'sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6,
    ];

    /** @var list<int> */
    private array $minutes;

    /** @var list<int> */
    private array $hours;

    /** @var list<int> */
    private array $daysOfMonth;

    /** @var list<int> */
    private array $months;

    /** @var list<int> */
    private array $daysOfWeek;

    private readonly bool $dayOfMonthRestricted;

    private readonly bool $dayOfWeekRestricted;

    public function __construct(private readonly string $expression)
    {
        $parts = preg_split('/\s+/', trim($expression));

        if ($parts === false || count($parts) !== 5) {
            throw new InvalidArgumentException(
                "The cron expression [{$expression}] must have five fields: minute hour day-of-month month day-of-week.",
            );
        }

        $this->minutes = $this->parseField($parts[0], 0, 59, []);
        $this->hours = $this->parseField($parts[1], 0, 23, []);
        $this->daysOfMonth = $this->parseField($parts[2], 1, 31, []);
        $this->months = $this->parseField($parts[3], 1, 12, self::MONTHS);
        $this->daysOfWeek = $this->normalizeWeekdays($this->parseField($parts[4], 0, 7, self::WEEKDAYS));

        $this->dayOfMonthRestricted = trim($parts[2]) !== '*';
        $this->dayOfWeekRestricted = trim($parts[4]) !== '*';
    }

    public function expression(): string
    {
        return $this->expression;
    }

    /**
     * Whether the expression fires at this instant, in its own timezone.
     */
    public function isDue(DateTimeInterface $now): bool
    {
        return $this->dayMatches($now)
            && in_array((int) $now->format('G'), $this->hours, true)
            && in_array((int) $now->format('i'), $this->minutes, true);
    }

    /**
     * The first minute at or after $after that matches.
     */
    public function nextRun(DateTimeInterface $after): ?DateTimeImmutable
    {
        $cursor = DateTimeImmutable::createFromInterface($after)->setTime(
            (int) $after->format('G'),
            (int) $after->format('i'),
            0,
        )->modify('+1 minute');

        $limit = $cursor->modify('+366 days');

        while ($cursor < $limit) {
            if (! $this->dayMatches($cursor)) {
                $cursor = $cursor->modify('+1 day')->setTime(0, 0);

                continue;
            }

            if (! in_array((int) $cursor->format('G'), $this->hours, true)) {
                $cursor = $cursor->modify('+1 hour');
                $cursor = $cursor->setTime((int) $cursor->format('G'), 0);

                continue;
            }

            if (in_array((int) $cursor->format('i'), $this->minutes, true)) {
                return $cursor;
            }

            $cursor = $cursor->modify('+1 minute');
        }

        return null;
    }

    private function dayMatches(DateTimeInterface $date): bool
    {
        if (! in_array((int) $date->format('n'), $this->months, true)) {
            return false;
        }

        $dayOfMonth = in_array((int) $date->format('j'), $this->daysOfMonth, true);
        $dayOfWeek = in_array((int) $date->format('w'), $this->daysOfWeek, true);

        if ($this->dayOfMonthRestricted && $this->dayOfWeekRestricted) {
            return $dayOfMonth || $dayOfWeek;
        }

        return $dayOfMonth && $dayOfWeek;
    }

    /**
     * @param  array<string, int>  $names
     * @return list<int>
     */
    private function parseField(string $field, int $min, int $max, array $names): array
    {
        $values = [];

        foreach (explode(',', $field) as $part) {
            $part = strtolower(trim($part));

            if ($part === '') {
                throw new InvalidArgumentException("The cron expression [{$this->expression}] has an empty field entry.");
            }

            $segments = explode('/', $part, 2);
            $range = $segments[0];
            $step = $segments[1] ?? null;
            $step = $step === null ? 1 : $this->number($step);

            if ($step < 1) {
                throw new InvalidArgumentException("The cron step in [{$part}] must be at least 1.");
            }

            if ($range === '*') {
                $start = $min;
                $end = $max;
            } elseif (str_contains($range, '-')) {
                [$from, $to] = explode('-', $range, 2);
                $start = $this->value($from, $names);
                $end = $this->value($to, $names);
            } else {
                $start = $this->value($range, $names);
                $end = str_contains($part, '/') ? $max : $start;
            }

            if ($start < $min || $end > $max || $start > $end) {
                throw new InvalidArgumentException(
                    "The cron range [{$part}] is outside [{$min}, {$max}] in [{$this->expression}].",
                );
            }

            for ($value = $start; $value <= $end; $value += $step) {
                $values[] = $value;
            }
        }

        $values = array_values(array_unique($values));
        sort($values);

        return $values;
    }

    /**
     * @param  array<string, int>  $names
     */
    private function value(string $raw, array $names): int
    {
        $raw = strtolower(trim($raw));

        if (isset($names[$raw])) {
            return $names[$raw];
        }

        return $this->number($raw);
    }

    private function number(string $raw): int
    {
        if (preg_match('/^\d+$/', $raw) !== 1) {
            throw new InvalidArgumentException("The cron value [{$raw}] in [{$this->expression}] is not a number or a known name.");
        }

        return (int) $raw;
    }

    /**
     * @param  list<int>  $days
     * @return list<int>
     */
    private function normalizeWeekdays(array $days): array
    {
        $normalized = [];

        foreach ($days as $day) {
            $normalized[] = $day === 7 ? 0 : $day;
        }

        $normalized = array_values(array_unique($normalized));
        sort($normalized);

        return $normalized;
    }
}
