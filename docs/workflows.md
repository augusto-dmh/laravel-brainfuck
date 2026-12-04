# Workflows

A workflow is a durable, queued series of steps. The run lives in the
`workflow_executions` table, so a crash loses at most the step in flight. The
`Workflow` object only carries input; `definition()` is called again in every
worker process.

```php
use Laravel\Brainfuck\Workflow\StepContext;
use Laravel\Brainfuck\Workflow\Workflow;
use Laravel\Brainfuck\Workflow\WorkflowDefinition;

final class PublishPost extends Workflow
{
    public function definition(): WorkflowDefinition
    {
        return (new WorkflowDefinition())
            ->step('render', function (StepContext $context): string {
                return render_post($context->inputValue('id'));
            })
            ->program('banner', '++++++++[>++++++++<-]>+.')  // Brainfuck step
            ->sleep(30)
            ->step('publish', fn (StepContext $context) => publish($context->output('render')))
            ->then(fn (array $outputs): array => ['published' => count($outputs)])
            ->catch(fn ($failure): null => report($failure->exception));
    }
}

$run = workflow()->start(new PublishPost(['id' => 7]));
```

## Steps

| Builder | Runs |
|---|---|
| `step($name, $closure)` | PHP work; the return value is checkpointed |
| `program($name, $source, $input = '')` | A Brainfuck program; previous string output is its input |
| `sleep($seconds)` | Delays the next step through the queue, not a blocked worker |

Consecutive sleeps add up. `tries()` sets the attempts per step (default 3) and
`timeout()` sets the step job timeout (default 60; zero disables it).

`then()` runs after the final step and stores a non-null return as the `result`
output. `catch()` runs once when the run has definitively failed.

## What a step sees

`StepContext` exposes the workflow, the persisted execution and the outputs so
far:

```php
$context->id();                 // execution id
$context->input();              // the run's input array
$context->inputValue('id');     // one input key
$context->outputs();            // step name => output
$context->output('render');     // one step's output
$context->previous();           // the most recent step's output
$context->execution();          // the WorkflowExecution model
```

## Durability

Every step write is conditional on the run still being at that position and
still `running`. A completed step checkpoints its output and the next position
before the next job is dispatched; duplicate jobs are therefore no-ops, and a
crash between checkpoint and dispatch is recoverable.

```bash
php artisan workflow:list [--limit=25]
php artisan workflow:show <id>
php artisan workflow:resume [--stale=60]   # re-dispatch stalled runs
php artisan workflow:cancel <id>
```

`workflow:resume` finds runs whose last update is older than `--stale` seconds
and dispatches their current step again. `workflow:cancel` only succeeds while
the run is still running.

## When to use one

Use a workflow when the work must survive a restart and must not run twice:
publishing, imports, multi-stage notifications, or anything that mixes PHP
steps with Brainfuck programs and waiting. For a single unit of work, a
[queued job](queues.md) is enough.

Next: [broadcasting](broadcasting.md).
