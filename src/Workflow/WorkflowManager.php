<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Workflow;

use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Queue\QueueManager;
use Laravel\Brainfuck\Support\Str;

/**
 * Starts, inspects, resumes and cancels workflow runs.
 */
final class WorkflowManager
{
    public function __construct(private readonly Application $application)
    {
    }

    /**
     * Persist a new run and dispatch its first step.
     */
    public function start(Workflow $workflow, ?string $queue = null): WorkflowExecution
    {
        $definition = $workflow->definition();

        if ($definition->count() === 0) {
            throw new WorkflowException('A workflow needs at least one step.');
        }

        [$position, $delay] = $definition->nextPosition(0);

        $execution = WorkflowExecution::create([
            'id' => Str::orderedUuid(),
            'workflow' => $workflow::class,
            'status' => WorkflowExecution::STATUS_RUNNING,
            'input' => $workflow->input(),
            'outputs' => [],
            'step' => $position,
            'available_at' => time() + $delay,
            'error' => null,
            'finished_at' => null,
        ]);

        $this->dispatch($execution, $workflow, $definition, $position, $delay, $queue);

        return $execution;
    }

    public function findById(string $id): ?WorkflowExecution
    {
        $execution = WorkflowExecution::find($id);

        return $execution instanceof WorkflowExecution ? $execution : null;
    }

    /**
     * @return list<WorkflowExecution>
     */
    public function all(int $limit = 25): array
    {
        $executions = WorkflowExecution::query()
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();

        return array_values(array_filter(
            $executions,
            static fn (mixed $execution): bool => $execution instanceof WorkflowExecution,
        ));
    }

    /**
     * Re-dispatch runs that stopped moving: the Web process died after
     * check-pointing, or a queued step was lost.
     *
     * @return int Number of runs resumed.
     */
    public function resume(int $staleSeconds = 60): int
    {
        $threshold = date('Y-m-d H:i:s', time() - max(1, $staleSeconds));

        $executions = WorkflowExecution::query()
            ->where('status', WorkflowExecution::STATUS_RUNNING)
            ->where('updated_at', '<=', $threshold)
            ->orderBy('updated_at', 'asc')
            ->limit(100)
            ->get();

        $resumed = 0;

        foreach ($executions as $execution) {
            if (! $execution instanceof WorkflowExecution) {
                continue;
            }

            $workflow = $this->workflowFor($execution);

            if ($workflow === null) {
                continue;
            }

            $delay = max(0, (int) $execution->getAttribute('available_at') - time());
            $this->dispatch($execution, $workflow, $workflow->definition(), $execution->step(), $delay, null);

            WorkflowExecution::query()
                ->where('id', $execution->getKey())
                ->update(['updated_at' => date('Y-m-d H:i:s')]);

            $resumed++;
        }

        return $resumed;
    }

    public function cancel(string $id): bool
    {
        $execution = $this->findById($id);

        if ($execution === null || ! $execution->isRunning()) {
            return false;
        }

        $now = date('Y-m-d H:i:s');

        return WorkflowExecution::query()
            ->where('id', $id)
            ->where('status', WorkflowExecution::STATUS_RUNNING)
            ->update([
                'status' => WorkflowExecution::STATUS_CANCELLED,
                'finished_at' => $now,
                'updated_at' => $now,
            ]) === 1;
    }

    /**
     * Rebuild the workflow object from its persisted class and input.
     */
    public function workflowFor(WorkflowExecution $execution): ?Workflow
    {
        $class = $execution->workflowClass();

        if (! class_exists($class) || ! is_subclass_of($class, Workflow::class)) {
            return null;
        }

        $input = $execution->getAttribute('input');

        return new $class(is_array($input) ? $input : []);
    }

    private function dispatch(
        WorkflowExecution $execution,
        Workflow $workflow,
        WorkflowDefinition $definition,
        int $position,
        int $delay,
        ?string $queue,
    ): void {
        $job = new RunWorkflowStep(
            $workflow,
            (string) $execution->getKey(),
            $position,
            $queue,
            tries: $definition->maxTries(),
            timeoutSeconds: $definition->timeoutSeconds(),
        );
        $manager = $this->queueManager();

        if ($delay > 0) {
            $manager->later($delay, $job, $queue);

            return;
        }

        $manager->push($job, $queue);
    }

    private function queueManager(): QueueManager
    {
        $manager = $this->application->make(QueueManager::class);

        if (! $manager instanceof QueueManager) {
            throw new WorkflowException('The queue manager could not be resolved.');
        }

        return $manager;
    }
}
