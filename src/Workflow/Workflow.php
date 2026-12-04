<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Workflow;

/**
 * A durable, queued series of steps.
 *
 * The workflow object holds only its input. definition() is called again in
 * every worker process, so steps can be closures, Brainfuck programs or plain
 * work; the run itself lives in the workflow_executions table, which makes it
 * resumable after a crash.
 */
abstract class Workflow
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function __construct(private readonly array $input = [])
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function input(): array
    {
        return $this->input;
    }

    public function inputValue(string $key, mixed $default = null): mixed
    {
        return $this->input[$key] ?? $default;
    }

    abstract public function definition(): WorkflowDefinition;
}
