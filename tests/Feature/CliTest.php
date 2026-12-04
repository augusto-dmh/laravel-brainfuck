<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Console\Application;
use PHPUnit\Framework\TestCase;

final class CliTest extends TestCase
{
    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            @unlink($file);
        }

        $this->temporaryFiles = [];
    }

    public function testHelloUsesTheTape(): void
    {
        [$code, $output] = $this->runCli(['hello']);

        self::assertSame(0, $code);
        self::assertSame("Hello, Brainfuck!\n", $output);
    }

    public function testVersion(): void
    {
        [$code, $output] = $this->runCli(['version']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Laravel Brainfuck '.Application::VERSION, $output);
    }

    public function testHelpListsCommands(): void
    {
        [$code, $output] = $this->runCli(['help']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Usage:', $output);
        self::assertStringContainsString('bf:serve', $output);
    }

    public function testEvalRunsInlineCode(): void
    {
        [$code, $output] = $this->runCli(['eval', '+.']);

        self::assertSame(0, $code);
        self::assertSame("\x01\n", $output);
    }

    public function testEvalPassesInput(): void
    {
        [$code, $output] = $this->runCli(['eval', ',[.,]', '--input=abc']);

        self::assertSame(0, $code);
        self::assertSame("abc\n", $output);
    }

    public function testRunExecutesAFile(): void
    {
        [$code, $output] = $this->runCli(['run', 'programs/hello.bf']);

        self::assertSame(0, $code);
        self::assertSame("Hello World!\n", $output);
    }

    public function testRunRejectsMissingFiles(): void
    {
        [$code, $output, $error] = $this->runCli(['run', 'programs/nope.bf']);

        self::assertSame(1, $code);
        self::assertSame('', $output);
        self::assertStringContainsString('Error:', $error);
    }

    public function testCompileWritesAnOptimizedProgram(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bf_min_');
        self::assertIsString($path);
        $this->temporaryFiles[] = $path;

        [$code, $output] = $this->runCli([
            'compile',
            'programs/hello.bf',
            '--output='.$path,
        ]);

        self::assertSame(0, $code);
        self::assertStringContainsString('Compiled hello.bf', $output);

        $compiled = file_get_contents($path);
        self::assertIsString($compiled);
        self::assertNotSame('', $compiled);
    }

    public function testCompilePrintsToStdoutWithoutOutputFlag(): void
    {
        [$code, $output] = $this->runCli(['compile', 'programs/hello.bf']);

        self::assertSame(0, $code);
        self::assertStringContainsString('++++++++', $output);
    }

    public function testRouteListShowsApplicationRoutes(): void
    {
        [$code, $output] = $this->runCli(['route:list']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Method', $output);
        self::assertStringContainsString('/hello/{name}', $output);
        self::assertStringContainsString('/echo', $output);
    }

    public function testUnknownCommandFails(): void
    {
        [$code, $output, $error] = $this->runCli(['dance']);

        self::assertSame(1, $code);
        self::assertSame('', $output);
        self::assertStringContainsString('Unknown command [dance]', $error);
    }

    public function testStepLimitIsReported(): void
    {
        [$code, , $error] = $this->runCli(['eval', '+[]', '--limit=50']);

        self::assertSame(1, $code);
        self::assertStringContainsString('Error:', $error);
        self::assertStringContainsString('step', strtolower($error));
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

        $application = new Application(dirname(__DIR__, 2));
        $exitCode = $application->run(['brainfuck', ...$arguments], $stdout, $stderr);

        rewind($stdout);
        rewind($stderr);

        $out = stream_get_contents($stdout);
        $err = stream_get_contents($stderr);

        self::assertIsString($out);
        self::assertIsString($err);

        return [$exitCode, $out, $err];
    }
}
