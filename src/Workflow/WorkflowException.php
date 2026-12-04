<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Workflow;

use RuntimeException;

/**
 * Raised when a workflow definition or execution cannot proceed.
 */
class WorkflowException extends RuntimeException
{
}
