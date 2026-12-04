<?php

declare(strict_types=1);

// End-to-end proof for Phase 4: a real SQLite database, the real migrations,
// the database queue, the worker, a durable workflow and the scheduler.
//
// Run with: php scripts/queue-smoke.php

require dirname(__DIR__).'/vendor/autoload.php';

use Laravel\Brainfuck\Database\Migrations\Migrator;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Queue\FailedJobRepository;
use Laravel\Brainfuck\Queue\Jobs\BrainfuckJob;
use Laravel\Brainfuck\Queue\Job;
use Laravel\Brainfuck\Queue\QueueManager;
use Laravel\Brainfuck\Queue\Worker;
use Laravel\Brainfuck\Schedule\Schedule;
use Laravel\Brainfuck\Schedule\ScheduleRunner;
use Laravel\Brainfuck\Workflow\StepContext;
use Laravel\Brainfuck\Workflow\Workflow;
use Laravel\Brainfuck\Workflow\WorkflowDefinition;
use Laravel\Brainfuck\Workflow\WorkflowExecution;
use Laravel\Brainfuck\Workflow\WorkflowManager;

final class SmokeWorkflow extends Workflow
{
    public function definition(): WorkflowDefinition
    {
        $output = (string) $this->inputValue('output', '');

        return (new WorkflowDefinition())
            ->step('greet', static fn (StepContext $context): string => 'A')
            ->program('echo', ',[.,]')
            ->step('record', static function (StepContext $context) use ($output): string {
                $value = (string) $context->output('echo');
                file_put_contents($output, $value, FILE_APPEND);

                return 'recorded:'.$value;
            })
            ->then(static fn (array $outputs): string => 'finished');
    }
}

final class SmokeFailingJob implements Job
{
    public function handle(): void
    {
        throw new RuntimeException('The smoke test expects this failure.');
    }
}

function check(bool $condition, string $label): void
{
    if (! $condition) {
        fwrite(STDERR, 'FAIL: '.$label.PHP_EOL);
        exit(1);
    }

    fwrite(STDOUT, 'ok: '.$label.PHP_EOL);
}

$root = sys_get_temp_dir().'/bf-phase4-smoke-'.bin2hex(random_bytes(4));
mkdir($root.'/config', 0777, true);

file_put_contents($root.'/config/app.php', "<?php\n\nreturn ['name' => 'Smoke', 'env' => 'testing', 'debug' => true, 'key' => 'smoke'];\n");
file_put_contents($root.'/config/database.php', "<?php\n\nreturn ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ".var_export($root.'/smoke.sqlite', true)."]]];\n");
file_put_contents($root.'/config/queue.php', "<?php\n\nreturn ['default' => 'database', 'connections' => ['sync' => ['driver' => 'sync'], 'database' => ['driver' => 'database', 'table' => 'jobs', 'retry_after' => 90]]];\n");
file_put_contents($root.'/config/cache.php', "<?php\n\nreturn ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']], 'prefix' => ''];\n");
file_put_contents($root.'/config/schedule.php', "<?php\n\nreturn ['timezone' => 'UTC', 'lock_path' => ".var_export($root.'/locks', true)."];\n");

$app = new Application($root);

$migrator = new Migrator($app->db()->connection(), dirname(__DIR__).'/database/migrations');
$ran = $migrator->migrate();
check(count($ran) === 7, 'the real migrations ran ('.count($ran).')');

$queue = $app->make(QueueManager::class);
check($queue instanceof QueueManager, 'the queue manager resolves from the container');

// The database queue, the worker and a Brainfuck job.
$brainfuckLog = $root.'/brainfuck.log';
$queue->push(new BrainfuckJob('++++++++[>++++++++<-]>+.', '', $brainfuckLog));
$worker = new Worker($queue, new FailedJobRepository());
check($worker->work(maxJobs: 1, stopWhenEmpty: true) === 1, 'the worker processed the Brainfuck job');
check(file_get_contents($brainfuckLog) === 'A', 'the Brainfuck job wrote its output');
check($queue->size() === 0, 'the job was deleted after success');

// Retries, failure recording and the failed-jobs repository.
$queue->push(new SmokeFailingJob());
$worker->work(maxJobs: 1, maxTries: 1, stopWhenEmpty: true);
check($queue->failed()->count() === 1, 'the exhausted job landed in failed_jobs');
check($queue->failed()->retry($queue->failed()->all()[0], $queue), 'a failed job can be retried');
check($queue->size() === 1, 'the retry put the job back on the queue');
$queue->clear();

// A durable workflow: step, Brainfuck step, completion hook.
$workflowLog = $root.'/workflow.log';
$workflows = $app->make(WorkflowManager::class);
check($workflows instanceof WorkflowManager, 'the workflow manager resolves from the container');

$execution = $workflows->start(new SmokeWorkflow(['output' => $workflowLog]));
check($execution instanceof WorkflowExecution, 'the workflow run was persisted');
$worker->work(maxJobs: 10, stopWhenEmpty: true);
$execution->refresh();
check($execution->getAttribute('status') === WorkflowExecution::STATUS_COMPLETED, 'the workflow completed');
check($execution->outputs() === ['greet' => 'A', 'echo' => 'A', 'record' => 'recorded:A', 'result' => 'finished'], 'the workflow checkpointed every output');
check(file_get_contents($workflowLog) === 'A', 'the Brainfuck step fed the next step');

// The scheduler: a due callback, a queued job event and a shell command.
$scheduleLog = $root.'/schedule.log';
$schedule = new Schedule();

$schedule->call(static function () use ($scheduleLog): void {
    file_put_contents($scheduleLog, 'callback', FILE_APPEND);
})
    ->description('Smoke callback')
    ->everyMinute()
    ->withoutOverlapping();

$schedule->job(new BrainfuckJob('++++++++[>++++++++<-]>+.', '', $root.'/scheduled-job.log'))->everyMinute()->description('Scheduled job');
$schedule->exec('php -r "echo 42;"')->everyMinute()->description('Scheduled command');

$runner = new ScheduleRunner($app);
$results = $runner->run($schedule, new DateTimeImmutable('2026-12-04 10:00:00', new DateTimeZone('UTC')));

check(count($results) === 3, 'the scheduler ran the three due events');
check($results[0]->succeeded() && file_get_contents($scheduleLog) === 'callback', 'the due callback ran');
check($results[1]->succeeded(), 'the scheduled job event was dispatched to the queue');

$worker->work(maxJobs: 10, stopWhenEmpty: true);
check(file_get_contents($root.'/scheduled-job.log') === 'A', 'the scheduled job ran through the queue');
check($results[2]->output === '42', 'the shell event captured its output');

// Cleanup.
foreach (glob($root.'/{,*/}*', GLOB_BRACE) ?: [] as $item) {
    if (is_file($item)) {
        @unlink($item);
    }
}

foreach ([$root.'/locks', $root.'/config', $root] as $directory) {
    @rmdir($directory);
}

fwrite(STDOUT, PHP_EOL.'Phase 4 smoke: all checks passed.'.PHP_EOL);
