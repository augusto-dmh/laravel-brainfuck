<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Workflow;

use JsonException;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Machine;
use Laravel\Brainfuck\Queue\HandlesFailures;
use Laravel\Brainfuck\Queue\HasMaxTries;
use Laravel\Brainfuck\Queue\HasTimeout;
use Laravel\Brainfuck\Queue\Job;
use Laravel\Brainfuck\Queue\QueueManager;
use Throwable;

/**
 * Runs one position of a workflow, then dispatches the next one.
 *
 * The job is safe to run twice: every write is conditional on the run still
 * being at this position, so a duplicate job becomes a no-op.
 */
final class RunWorkflowStep implements Job, HasMaxTries, HasTimeout, HandlesFailures
{
    public function __construct(
        private readonly Workflow $workflow,
        private readonly string $executionId,
        private readonly int $position,
        private readonly ?string $queue = null,
        private readonly bool $rescheduled = false,
        private readonly int $tries = 3,
        private readonly int $timeoutSeconds = 60,
    ) {
    }

    public function handle(): void
    {
        $execution = $this->execution();

        if ($execution === null || ! $execution->isRunning()) {
            return;
        }

        $availableAt = (int) $execution->getAttribute('available_at');

        if ($availableAt > time()) {
            if (! $this->rescheduled) {
                $this->dispatch($this->position, $availableAt - time(), true);
            }

            return;
        }

        if ($execution->step() !== $this->position) {
            return;
        }

        $definition = $this->workflow->definition();
        $now = date('Y-m-d H:i:s');

        if ($this->position < $definition->count()) {
            $this->runStep($execution, $definition, $now);

            return;
        }

        $this->complete($execution, $definition, $now);
    }

    public function maxTries(): int
    {
        return max(1, $this->tries);
    }

    public function timeout(): int
    {
        return max(0, $this->timeoutSeconds);
    }

    public function failed(Throwable $exception): void
    {
        $execution = $this->execution();

        if ($execution === null || ! $execution->isRunning()) {
            return;
        }

        $definition = $this->workflow->definition();
        $step = $definition->at($this->position);
        $name = $step instanceof WorkflowStep ? $step->name : 'completion';
        $now = date('Y-m-d H:i:s');
        $error = $exception::class.': '.$exception->getMessage();

        $affected = WorkflowExecution::query()
            ->where('id', $this->executionId)
            ->where('status', WorkflowExecution::STATUS_RUNNING)
            ->where('step', $this->position)
            ->update([
                'status' => WorkflowExecution::STATUS_FAILED,
                'error' => $error,
                'finished_at' => $now,
                'updated_at' => $now,
            ]);

        if ($affected !== 1) {
            return;
        }

        $failure = $definition->failure();

        if ($failure === null) {
            return;
        }

        try {
            $failure(
                new WorkflowFailure($this->executionId, $name, $exception->getMessage(), $exception),
                new StepContext($this->workflow, $execution),
            );
        } catch (Throwable $hookException) {
            WorkflowExecution::query()->where('id', $this->executionId)->update([
                'error' => $error."\nFailure hook: ".$hookException::class.': '.$hookException->getMessage(),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    private function runStep(WorkflowExecution $execution, WorkflowDefinition $definition, string $now): void
    {
        $step = $definition->at($this->position);

        if ($step === null) {
            return;
        }

        $outputs = $execution->outputs();

        if (! $step->isSleep()) {
            $outputs[$step->name] = $this->execute($step, new StepContext($this->workflow, $execution));
        }

        [$next, $delay] = $definition->nextPosition($this->position + 1);
        $total = $definition->hasCompletionHook() ? $definition->count() + 1 : $definition->count();
        $done = $next >= $total;

        $affected = WorkflowExecution::query()
            ->where('id', $this->executionId)
            ->where('status', WorkflowExecution::STATUS_RUNNING)
            ->where('step', $this->position)
            ->update([
                'outputs' => $this->encode($outputs, $step->name),
                'step' => $next,
                'available_at' => time() + $delay,
                'status' => $done ? WorkflowExecution::STATUS_COMPLETED : WorkflowExecution::STATUS_RUNNING,
                'finished_at' => $done ? $now : null,
                'updated_at' => $now,
            ]);

        if ($affected !== 1 || $done) {
            return;
        }

        $this->dispatch($next, $delay, false);
    }

    private function complete(WorkflowExecution $execution, WorkflowDefinition $definition, string $now): void
    {
        $outputs = $execution->outputs();
        $completion = $definition->completion();

        if ($completion !== null) {
            $result = $completion($outputs, new StepContext($this->workflow, $execution));

            if ($result !== null) {
                $outputs['result'] = $result;
            }
        }

        WorkflowExecution::query()
            ->where('id', $this->executionId)
            ->where('status', WorkflowExecution::STATUS_RUNNING)
            ->where('step', $this->position)
            ->update([
                'outputs' => $this->encode($outputs, 'completion'),
                'step' => $this->position + 1,
                'status' => WorkflowExecution::STATUS_COMPLETED,
                'finished_at' => $now,
                'updated_at' => $now,
            ]);
    }

    private function execute(WorkflowStep $step, StepContext $context): mixed
    {
        if ($step->isProgram()) {
            $previous = $context->previous();
            $input = is_string($previous) ? $previous : $step->input;

            return (new Machine())->run($step->source, $input);
        }

        if ($step->action === null) {
            throw new WorkflowException("The workflow step [{$step->name}] has no action.");
        }

        return ($step->action)($context);
    }

    /**
     * @param  array<string, mixed>  $outputs
     */
    private function encode(array $outputs, string $step): string
    {
        try {
            return json_encode($outputs, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new WorkflowException(
                "The output of the workflow step [{$step}] cannot be stored as JSON: ".$exception->getMessage(),
                0,
                $exception,
            );
        }
    }

    private function dispatch(int $position, int $delay, bool $rescheduled): void
    {
        $application = Application::instance();

        if ($application === null) {
            throw new WorkflowException('Workflow steps require a bootstrapped application.');
        }

        $queue = $application->make(QueueManager::class);

        if (! $queue instanceof QueueManager) {
            throw new WorkflowException('The queue manager could not be resolved.');
        }

        $job = new self(
            $this->workflow,
            $this->executionId,
            $position,
            $this->queue,
            $rescheduled,
            $this->tries,
            $this->timeoutSeconds,
        );

        if ($delay > 0) {
            $queue->later($delay, $job, $this->queue);

            return;
        }

        $queue->push($job, $this->queue);
    }

    private function execution(): ?WorkflowExecution
    {
        $execution = WorkflowExecution::find($this->executionId);

        return $execution instanceof WorkflowExecution ? $execution : null;
    }
}
