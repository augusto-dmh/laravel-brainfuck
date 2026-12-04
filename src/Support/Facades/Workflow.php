<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Workflow\WorkflowManager;

/**
 * @method static \Laravel\Brainfuck\Workflow\WorkflowExecution start(\Laravel\Brainfuck\Workflow\Workflow $workflow, string|null $queue = null)
 * @method static \Laravel\Brainfuck\Workflow\WorkflowExecution|null findById(string $id)
 * @method static list<\Laravel\Brainfuck\Workflow\WorkflowExecution> all(int $limit = 25)
 * @method static int resume(int $staleSeconds = 60)
 * @method static bool cancel(string $id)
 * @method static \Laravel\Brainfuck\Workflow\Workflow|null workflowFor(\Laravel\Brainfuck\Workflow\WorkflowExecution $execution)
 */
final class Workflow extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return WorkflowManager::class;
    }
}
