<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Workflow;

use Closure;
use InvalidArgumentException;

/**
 * The ordered steps of a workflow, built fluently in definition().
 */
final class WorkflowDefinition
{
    /** @var list<WorkflowStep> */
    private array $steps = [];

    private int $retries = 3;

    private int $timeout = 60;

    /** @var null|Closure(array<string, mixed>, StepContext): mixed */
    private ?Closure $completion = null;

    /** @var null|Closure(WorkflowFailure, StepContext): void */
    private ?Closure $failure = null;

    /**
     * @param  Closure(StepContext): mixed  $action
     */
    public function step(string $name, Closure $action): self
    {
        $this->steps[] = new WorkflowStep($this->uniqueName($name), WorkflowStep::KIND_ACTION, action: $action);

        return $this;
    }

    /**
     * Run a Brainfuck program as a step. Its input is the previous step's
     * output when that output is a string, otherwise the given input.
     */
    public function program(string $name, string $source, string $input = ''): self
    {
        $this->steps[] = new WorkflowStep(
            $this->uniqueName($name),
            WorkflowStep::KIND_PROGRAM,
            source: $source,
            input: $input,
        );

        return $this;
    }

    /**
     * Wait before the next step. Consecutive sleeps add up.
     */
    public function sleep(int $seconds): self
    {
        if ($seconds < 1) {
            throw new InvalidArgumentException('A workflow sleep must be at least one second.');
        }

        $this->steps[] = new WorkflowStep('sleep-'.count($this->steps), WorkflowStep::KIND_SLEEP, seconds: $seconds);

        return $this;
    }

    /**
     * Runs after the final step. A non-null return value is stored as the
     * run's "result" output.
     *
     * @param  Closure(array<string, mixed>, StepContext): mixed  $callback
     */
    public function then(Closure $callback): self
    {
        $this->completion = $callback;

        return $this;
    }

    /**
     * Runs once when the run has definitively failed.
     *
     * @param  Closure(WorkflowFailure, StepContext): void  $callback
     */
    public function catch(Closure $callback): self
    {
        $this->failure = $callback;

        return $this;
    }

    /**
     * How many attempts each step gets before the run fails. Default 3.
     */
    public function tries(int $tries): self
    {
        $this->retries = max(1, $tries);

        return $this;
    }

    /**
     * Timeout for each step job, in seconds. Zero disables it.
     */
    public function timeout(int $seconds): self
    {
        $this->timeout = max(0, $seconds);

        return $this;
    }

    public function maxTries(): int
    {
        return $this->retries;
    }

    public function timeoutSeconds(): int
    {
        return $this->timeout;
    }

    /**
     * @return list<WorkflowStep>
     */
    public function steps(): array
    {
        return $this->steps;
    }

    public function count(): int
    {
        return count($this->steps);
    }

    public function at(int $position): ?WorkflowStep
    {
        return $this->steps[$position] ?? null;
    }

    public function hasCompletionHook(): bool
    {
        return $this->completion !== null;
    }

    public function completion(): ?Closure
    {
        return $this->completion;
    }

    public function hasFailureHook(): bool
    {
        return $this->failure !== null;
    }

    public function failure(): ?Closure
    {
        return $this->failure;
    }

    /**
     * The next runnable position, skipping sleeps and summing their delays.
     *
     * @return array{0: int, 1: int}
     */
    public function nextPosition(int $from): array
    {
        $position = $from;
        $delay = 0;

        while (isset($this->steps[$position]) && $this->steps[$position]->isSleep()) {
            $delay += $this->steps[$position]->seconds;
            $position++;
        }

        return [$position, $delay];
    }

    private function uniqueName(string $name): string
    {
        foreach ($this->steps as $step) {
            if ($step->name === $name) {
                throw new InvalidArgumentException("A workflow step named [{$name}] already exists.");
            }
        }

        return $name;
    }
}
