<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Workflow;

/**
 * What a step sees: the workflow, its persisted run and the outputs so far.
 */
final class StepContext
{
    public function __construct(
        private readonly Workflow $workflow,
        private readonly WorkflowExecution $execution,
    ) {
    }

    public function workflow(): Workflow
    {
        return $this->workflow;
    }

    public function execution(): WorkflowExecution
    {
        return $this->execution;
    }

    public function id(): string
    {
        return (string) $this->execution->getKey();
    }

    /**
     * @return array<string, mixed>
     */
    public function input(): array
    {
        $input = $this->execution->getAttribute('input');

        return is_array($input) ? $input : $this->workflow->input();
    }

    public function inputValue(string $key, mixed $default = null): mixed
    {
        return $this->input()[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function outputs(): array
    {
        $outputs = $this->execution->getAttribute('outputs');

        return is_array($outputs) ? $outputs : [];
    }

    public function output(string $step): mixed
    {
        return $this->outputs()[$step] ?? null;
    }

    /**
     * The output of the most recently completed step.
     */
    public function previous(): mixed
    {
        $outputs = $this->outputs();

        if ($outputs === []) {
            return null;
        }

        return $outputs[array_key_last($outputs)];
    }
}
