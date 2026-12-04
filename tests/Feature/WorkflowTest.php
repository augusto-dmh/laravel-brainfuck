<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use InvalidArgumentException;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Queue\FailedJobRepository;
use Laravel\Brainfuck\Queue\QueueManager;
use Laravel\Brainfuck\Queue\Worker;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Workflow\RunWorkflowStep;
use Laravel\Brainfuck\Workflow\StepContext;
use Laravel\Brainfuck\Workflow\Workflow;
use Laravel\Brainfuck\Workflow\WorkflowDefinition;
use Laravel\Brainfuck\Workflow\WorkflowException;
use Laravel\Brainfuck\Workflow\WorkflowExecution;
use Laravel\Brainfuck\Workflow\WorkflowFailure;
use Laravel\Brainfuck\Workflow\WorkflowManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WorkflowTest extends TestCase
{
    private string $basePath = '';

    private string $log = '';

    private Application $app;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-workflow-'.bin2hex(random_bytes(4));
        $this->log = $this->basePath.'/workflow.log';
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database', 0777, true);

        file_put_contents(
            $this->basePath.'/config/app.php',
            "<?php\n\nreturn ".var_export([
                'name' => 'Workflow Test',
                'env' => 'testing',
                'debug' => true,
                'url' => 'https://example.test',
                'key' => 'test-key',
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/database.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => ['driver' => 'sqlite', 'database' => $this->basePath.'/database/database.sqlite'],
                ],
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/queue.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'database',
                'connections' => [
                    'sync' => ['driver' => 'sync'],
                    'database' => ['driver' => 'database', 'table' => 'jobs', 'retry_after' => 90],
                ],
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/cache.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'array',
                'stores' => ['array' => ['driver' => 'array']],
                'prefix' => '',
            ], true).";\n",
        );

        $this->app = new Application($this->basePath);

        $this->app->db()->schema()->create('jobs', function (Blueprint $table): void {
            $table->string('id', 36);
            $table->primary('id');
            $table->string('queue')->index();
            $table->text('payload');
            $table->integer('attempts')->default(0);
            $table->integer('available_at');
            $table->integer('reserved_at')->nullable();
            $table->integer('created_at');
            $table->index(['queue', 'available_at']);
        });

        $this->app->db()->schema()->create('failed_jobs', function (Blueprint $table): void {
            $table->string('id', 36);
            $table->primary('id');
            $table->string('queue')->index();
            $table->text('payload');
            $table->text('exception');
            $table->integer('failed_at')->index();
        });

        /** @var object{up: \Closure} $migration */
        $migration = require dirname(__DIR__, 2).'/database/migrations/2026_12_03_000007_create_workflow_executions_table.php';
        $migration->up($this->app->db()->schema());
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();

        $this->deleteDirectory($this->basePath);
    }

    public function testAWorkflowRunsItsStepsInOrderAndCheckpointsOutputs(): void
    {
        $execution = $this->workflows()->start(new PipelineWorkflow(['log' => $this->log]));

        self::assertTrue($execution->isRunning());
        self::assertSame(0, $execution->step());

        $this->work();

        $execution->refresh();
        self::assertSame(WorkflowExecution::STATUS_COMPLETED, $execution->getAttribute('status'));
        self::assertSame(
            ['first' => 'one', 'second' => 'two', 'result' => 'finished'],
            $execution->outputs(),
        );
        self::assertSame('firstsecond:onedone', file_get_contents($this->log));
        self::assertSame(3, $execution->step());
        self::assertIsString($execution->getAttribute('finished_at'));
        self::assertNull($execution->getAttribute('error'));
    }

    public function testSleepStepsDelayTheNextStep(): void
    {
        $manager = $this->manager();
        $execution = $this->workflows()->start(new SleepingWorkflow(['log' => $this->log]));

        $this->work();

        $execution->refresh();
        self::assertSame(WorkflowExecution::STATUS_RUNNING, $execution->getAttribute('status'));
        self::assertSame(1, $manager->size(), 'The next step must wait for the sleep.');
        self::assertGreaterThanOrEqual(time() + 29, (int) $execution->getAttribute('available_at'));
        self::assertSame('prepare', (string) file_get_contents($this->log));

        $this->app->db()->table('jobs')->update(['available_at' => time() - 1]);
        $this->app->db()->table('workflow_executions')->update(['available_at' => time() - 1]);

        $this->work();

        $execution->refresh();
        self::assertSame(WorkflowExecution::STATUS_COMPLETED, $execution->getAttribute('status'));
        self::assertSame('preparefinish', file_get_contents($this->log));
    }

    public function testBrainfuckStepsReceiveThePreviousOutput(): void
    {
        $execution = $this->workflows()->start(new BrainfuckWorkflow());

        $this->work();

        $execution->refresh();
        self::assertSame(WorkflowExecution::STATUS_COMPLETED, $execution->getAttribute('status'));
        self::assertSame(['greet' => 'A', 'echo' => 'A'], $execution->outputs());
    }

    public function testAFailingStepFailsTheRunAndCallsTheFailureHook(): void
    {
        $manager = $this->manager();
        $execution = $this->workflows()->start(new FailingWorkflow(['log' => $this->log]));

        $worker = new Worker($manager, new FailedJobRepository());
        $worker->work(maxJobs: 1, maxTries: 1, stopWhenEmpty: true);

        $execution->refresh();
        self::assertSame(WorkflowExecution::STATUS_FAILED, $execution->getAttribute('status'));
        self::assertStringContainsString('RuntimeException: Step exploded.', (string) $execution->getAttribute('error'));
        self::assertSame(1, $manager->failed()->count());
        self::assertSame('caught:Step exploded.', (string) file_get_contents($this->log));
    }

    public function testAStepIsRetriedBeforeTheRunFails(): void
    {
        $manager = $this->manager();
        $execution = $this->workflows()->start(new FailingWorkflow(['log' => $this->log]));

        $worker = new Worker($manager, new FailedJobRepository());

        self::assertSame(1, $worker->work(maxJobs: 1, stopWhenEmpty: true));
        self::assertSame(0, $manager->failed()->count(), 'The first attempt must be released.');
        self::assertSame(1, $manager->size());

        $this->app->db()->table('jobs')->update(['available_at' => time() - 1]);

        self::assertSame(1, $worker->work(maxJobs: 1, stopWhenEmpty: true));
        self::assertSame(1, $manager->failed()->count());

        $execution->refresh();
        self::assertSame(WorkflowExecution::STATUS_FAILED, $execution->getAttribute('status'));
    }

    public function testResumeRedispatchesStalledRuns(): void
    {
        $manager = $this->manager();
        $workflows = $this->workflows();
        $execution = $workflows->start(new PipelineWorkflow(['log' => $this->log]));

        $manager->clear();
        $this->app->db()->table('workflow_executions')->update([
            'updated_at' => date('Y-m-d H:i:s', time() - 600),
        ]);

        self::assertSame(1, $workflows->resume(60));
        self::assertSame(1, $manager->size());

        $this->work();

        $execution->refresh();
        self::assertSame(WorkflowExecution::STATUS_COMPLETED, $execution->getAttribute('status'));
    }

    public function testCancelStopsARun(): void
    {
        $workflows = $this->workflows();
        $execution = $workflows->start(new PipelineWorkflow(['log' => $this->log]));
        $id = (string) $execution->getKey();

        self::assertTrue($workflows->cancel($id));

        self::assertSame(1, $this->work());

        $execution->refresh();
        self::assertSame(WorkflowExecution::STATUS_CANCELLED, $execution->getAttribute('status'));
        self::assertFileDoesNotExist($this->log);
        self::assertFalse($workflows->cancel($id));
    }

    public function testDuplicateStepJobsAreNoOps(): void
    {
        $manager = $this->manager();
        $workflows = $this->workflows();
        $workflow = new PipelineWorkflow(['log' => $this->log]);
        $execution = $workflows->start($workflow);

        $manager->push(new RunWorkflowStep($workflow, (string) $execution->getKey(), 0));

        $this->work();

        $execution->refresh();
        self::assertSame(WorkflowExecution::STATUS_COMPLETED, $execution->getAttribute('status'));
        self::assertSame(
            ['first' => 'one', 'second' => 'two', 'result' => 'finished'],
            $execution->outputs(),
        );
        self::assertSame('firstsecond:onedone', file_get_contents($this->log));
    }

    public function testDefinitionsRejectEmptyRunsDuplicateStepsAndZeroSleeps(): void
    {
        try {
            $this->workflows()->start(new EmptyWorkflow());
            self::fail('An empty workflow must not start.');
        } catch (WorkflowException $exception) {
            self::assertStringContainsString('at least one step', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        (new WorkflowDefinition())
            ->step('same', static fn (StepContext $context): string => 'one')
            ->step('same', static fn (StepContext $context): string => 'two');
    }

    public function testSleepMustBePositive(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new WorkflowDefinition())->sleep(0);
    }

    public function testTheManagerListsAndFindsRuns(): void
    {
        $workflows = $this->workflows();
        $first = $workflows->start(new PipelineWorkflow(['log' => $this->log]));
        $second = $workflows->start(new BrainfuckWorkflow());

        $found = $workflows->findById((string) $first->getKey());
        self::assertInstanceOf(WorkflowExecution::class, $found);
        self::assertSame(PipelineWorkflow::class, $found->workflowClass());

        $all = $workflows->all(10);
        self::assertCount(2, $all);
        self::assertContainsOnlyInstancesOf(WorkflowExecution::class, $all);

        self::assertNotSame($first->getKey(), $second->getKey());
        self::assertNull($workflows->findById('missing'));
    }

    private function work(int $maxJobs = 20): int
    {
        $worker = new Worker($this->manager(), new FailedJobRepository());

        return $worker->work(maxJobs: $maxJobs, stopWhenEmpty: true);
    }

    private function manager(): QueueManager
    {
        $manager = $this->app->make(QueueManager::class);
        self::assertInstanceOf(QueueManager::class, $manager);

        return $manager;
    }

    private function workflows(): WorkflowManager
    {
        $manager = $this->app->make(WorkflowManager::class);
        self::assertInstanceOf(WorkflowManager::class, $manager);

        return $manager;
    }

    private function deleteDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $full = $path.'/'.$item;

            if (is_dir($full)) {
                $this->deleteDirectory($full);

                continue;
            }

            @unlink($full);
        }

        @rmdir($path);
    }
}

final class PipelineWorkflow extends Workflow
{
    public function definition(): WorkflowDefinition
    {
        $log = (string) $this->inputValue('log', '');

        return (new WorkflowDefinition())
            ->step('first', static function (StepContext $context) use ($log): string {
                file_put_contents($log, 'first', FILE_APPEND);

                return 'one';
            })
            ->step('second', static function (StepContext $context) use ($log): string {
                file_put_contents($log, 'second:'.(string) $context->output('first'), FILE_APPEND);

                return 'two';
            })
            ->then(static function (array $outputs) use ($log): string {
                file_put_contents($log, 'done', FILE_APPEND);

                return 'finished';
            });
    }
}

final class SleepingWorkflow extends Workflow
{
    public function definition(): WorkflowDefinition
    {
        $log = (string) $this->inputValue('log', '');

        return (new WorkflowDefinition())
            ->step('prepare', static function (StepContext $context) use ($log): string {
                file_put_contents($log, 'prepare', FILE_APPEND);

                return 'ready';
            })
            ->sleep(30)
            ->step('finish', static function (StepContext $context) use ($log): string {
                file_put_contents($log, 'finish', FILE_APPEND);

                return 'done';
            });
    }
}

final class BrainfuckWorkflow extends Workflow
{
    public function definition(): WorkflowDefinition
    {
        return (new WorkflowDefinition())
            ->step('greet', static fn (StepContext $context): string => 'A')
            ->program('echo', ',[.,]');
    }
}

final class FailingWorkflow extends Workflow
{
    public function definition(): WorkflowDefinition
    {
        $log = (string) $this->inputValue('log', '');

        return (new WorkflowDefinition())
            ->tries(2)
            ->step('explode', static function (StepContext $context): never {
                throw new RuntimeException('Step exploded.');
            })
            ->catch(static function (WorkflowFailure $failure) use ($log): void {
                file_put_contents($log, 'caught:'.$failure->message, FILE_APPEND);
            });
    }
}

final class EmptyWorkflow extends Workflow
{
    public function definition(): WorkflowDefinition
    {
        return new WorkflowDefinition();
    }
}
