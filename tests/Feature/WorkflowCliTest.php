<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Console\Application as Console;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Workflow\StepContext;
use Laravel\Brainfuck\Workflow\Workflow;
use Laravel\Brainfuck\Workflow\WorkflowDefinition;
use Laravel\Brainfuck\Workflow\WorkflowManager;
use PHPUnit\Framework\TestCase;

final class WorkflowCliTest extends TestCase
{
    private string $root = '';

    private string $log = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/bf-workflowcli-'.bin2hex(random_bytes(4));
        $this->log = $this->root.'/workflow.log';
        mkdir($this->root.'/config', 0777, true);
        mkdir($this->root.'/database/migrations', 0777, true);

        file_put_contents(
            $this->root.'/config/app.php',
            "<?php\n\nreturn ".var_export([
                'name' => 'Workflow CLI',
                'env' => 'testing',
                'debug' => true,
                'url' => 'https://example.test',
                'key' => 'test-key',
            ], true).";\n",
        );

        file_put_contents(
            $this->root.'/config/database.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => ['driver' => 'sqlite', 'database' => $this->root.'/database/database.sqlite'],
                ],
            ], true).";\n",
        );

        file_put_contents(
            $this->root.'/config/queue.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'database',
                'connections' => [
                    'sync' => ['driver' => 'sync'],
                    'database' => ['driver' => 'database', 'table' => 'jobs', 'retry_after' => 90],
                ],
            ], true).";\n",
        );

        file_put_contents(
            $this->root.'/config/cache.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'array',
                'stores' => ['array' => ['driver' => 'array']],
                'prefix' => '',
            ], true).";\n",
        );

        foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [] as $source) {
            copy($source, $this->root.'/database/migrations/'.basename($source));
        }

        new Application($this->root);

        [$code, , $err] = $this->runCli(['migrate']);
        self::assertSame(0, $code, $err);
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();
        Env::reset();

        $this->deleteDirectory($this->root);
    }

    public function testListShowAndCancel(): void
    {
        $execution = $this->workflows()->start(new CliPipelineWorkflow(['log' => $this->log]));
        $id = (string) $execution->getKey();

        [$code, $out] = $this->runCli(['workflow:list']);

        self::assertSame(0, $code);
        self::assertStringContainsString($id, $out);
        self::assertStringContainsString(CliPipelineWorkflow::class, $out);
        self::assertStringContainsString('running', $out);

        [$code, $out] = $this->runCli(['workflow:show', $id]);

        self::assertSame(0, $code);
        self::assertStringContainsString('Status', $out);
        self::assertStringContainsString('running', $out);
        self::assertStringContainsString('Input', $out);
        self::assertStringContainsString('Outputs', $out);

        [$code, $out] = $this->runCli(['workflow:cancel', $id]);

        self::assertSame(0, $code);
        self::assertStringContainsString('Cancelled', $out);

        [$code, $out] = $this->runCli(['workflow:show', $id]);

        self::assertSame(0, $code);
        self::assertStringContainsString('cancelled', $out);

        [$code, , $err] = $this->runCli(['workflow:cancel', $id]);

        self::assertSame(1, $code);
        self::assertStringContainsString('No running workflow execution matches', $err);

        [$code, , $err] = $this->runCli(['workflow:cancel']);

        self::assertSame(1, $code);
        self::assertStringContainsString('Usage:', $err);

        [$code, , $err] = $this->runCli(['workflow:show', 'missing']);

        self::assertSame(1, $code);
        self::assertStringContainsString('No workflow execution matches [missing].', $err);
    }

    public function testResumeAndTheWorkerCompleteAStalledRun(): void
    {
        $execution = $this->workflows()->start(new CliPipelineWorkflow(['log' => $this->log]));
        $id = (string) $execution->getKey();

        app()->db()->table('jobs')->delete();
        app()->db()->table('workflow_executions')->update([
            'updated_at' => date('Y-m-d H:i:s', time() - 600),
        ]);

        [$code, $out] = $this->runCli(['workflow:resume', '--stale=60']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Resumed 1 workflow run(s)', $out);

        [$code, $out, $err] = $this->runCli(['queue:work', '--stop-when-empty', '--memory=0']);

        self::assertSame(0, $code, $err);
        self::assertStringContainsString('Processed 2 job(s).', $out);
        self::assertStringContainsString('first', (string) file_get_contents($this->log));

        [$code, $out] = $this->runCli(['workflow:show', $id]);

        self::assertSame(0, $code);
        self::assertStringContainsString('completed', $out);
        self::assertStringContainsString('"result":"finished"', $out);
        self::assertSame('firstdone', (string) file_get_contents($this->log));
    }

    private function workflows(): WorkflowManager
    {
        $manager = app(WorkflowManager::class);
        self::assertInstanceOf(WorkflowManager::class, $manager);

        return $manager;
    }

    /**
     * @param  list<string>  $arguments
     * @return array{0: int, 1: string, 2: string}
     */
    private function runCli(array $arguments): array
    {
        $stdout = fopen('php://memory', 'r+');
        $stderr = fopen('php://memory', 'r+');

        self::assertIsResource($stdout);
        self::assertIsResource($stderr);

        $exitCode = (new Console($this->root))->run(['brainfuck', ...$arguments], $stdout, $stderr);

        rewind($stdout);
        rewind($stderr);

        $out = stream_get_contents($stdout);
        $err = stream_get_contents($stderr);

        self::assertIsString($out);
        self::assertIsString($err);

        return [$exitCode, $out, $err];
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

final class CliPipelineWorkflow extends Workflow
{
    public function definition(): WorkflowDefinition
    {
        $log = (string) $this->inputValue('log', '');

        return (new WorkflowDefinition())
            ->step('first', static function (StepContext $context) use ($log): string {
                file_put_contents($log, 'first', FILE_APPEND);

                return 'one';
            })
            ->then(static function (array $outputs) use ($log): string {
                file_put_contents($log, 'done', FILE_APPEND);

                return 'finished';
            });
    }
}
