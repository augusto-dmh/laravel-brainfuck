<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Workflow;

use Closure;

/**
 * One entry in a workflow definition.
 */
final class WorkflowStep
{
    public const KIND_ACTION = 'action';

    public const KIND_PROGRAM = 'program';

    public const KIND_SLEEP = 'sleep';

    /**
     * @param  null|Closure(StepContext): mixed  $action
     */
    public function __construct(
        public readonly string $name,
        public readonly string $kind,
        public readonly ?Closure $action = null,
        public readonly string $source = '',
        public readonly string $input = '',
        public readonly int $seconds = 0,
    ) {
    }

    public function isSleep(): bool
    {
        return $this->kind === self::KIND_SLEEP;
    }

    public function isProgram(): bool
    {
        return $this->kind === self::KIND_PROGRAM;
    }
}
