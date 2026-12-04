<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Workflow;

use Laravel\Brainfuck\Database\Model;

/**
 * The persisted state of one workflow run.
 *
 * Every completed step checkpoints its output and the next position in this
 * row, so a worker that dies mid-run loses at most the step in flight.
 */
final class WorkflowExecution extends Model
{
    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    protected string $table = 'workflow_executions';

    protected bool $incrementing = false;

    /** @var list<string> */
    protected array $fillable = [
        'id',
        'workflow',
        'status',
        'input',
        'outputs',
        'step',
        'available_at',
        'error',
        'finished_at',
    ];

    /** @var array<string, string> */
    protected array $casts = [
        'input' => 'array',
        'outputs' => 'array',
        'step' => 'int',
        'available_at' => 'int',
    ];

    public function isRunning(): bool
    {
        return $this->getAttribute('status') === self::STATUS_RUNNING;
    }

    public function isFinished(): bool
    {
        return in_array($this->getAttribute('status'), [
            self::STATUS_COMPLETED,
            self::STATUS_FAILED,
            self::STATUS_CANCELLED,
        ], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function outputs(): array
    {
        $outputs = $this->getAttribute('outputs');

        return is_array($outputs) ? $outputs : [];
    }

    public function step(): int
    {
        return (int) $this->getAttribute('step');
    }

    public function workflowClass(): string
    {
        $class = $this->getAttribute('workflow');

        return is_string($class) ? $class : '';
    }
}
