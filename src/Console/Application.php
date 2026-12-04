<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Console;

use Laravel\Brainfuck\Bf;
use Laravel\Brainfuck\Cache\CacheManager;
use Laravel\Brainfuck\Compiler;
use Laravel\Brainfuck\Database\DatabaseManager;
use Laravel\Brainfuck\Database\Migrations\Migrator;
use Laravel\Brainfuck\Database\Seeder;
use Laravel\Brainfuck\Foundation\Application as FoundationApplication;
use Laravel\Brainfuck\Http\Route;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Machine;
use Laravel\Brainfuck\Program;
use Laravel\Brainfuck\Queue\QueueJob;
use Laravel\Brainfuck\Queue\QueueManager;
use Laravel\Brainfuck\Queue\RestartSignal;
use Laravel\Brainfuck\Queue\Worker;
use Laravel\Brainfuck\Schedule\Schedule;
use Laravel\Brainfuck\Schedule\ScheduleRunner;
use Laravel\Brainfuck\Schedule\TaskResult;
use Laravel\Brainfuck\Support\Str;
use Laravel\Brainfuck\Workflow\WorkflowManager;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

final class Application
{
    public const VERSION = '0.5.0';

    private readonly string $root;

    public function __construct(?string $root = null)
    {
        $this->root = $root ?? dirname(__DIR__, 2);
    }

    /**
     * @param  list<string>  $argv
     * @param  resource|null  $stdout
     * @param  resource|null  $stderr
     */
    public function run(array $argv, $stdout = null, $stderr = null): int
    {
        $out = $stdout ?? STDOUT;
        $err = $stderr ?? STDERR;

        $command = $argv[1] ?? 'help';
        $command = match ($command) {
            'bf:run' => 'run',
            'bf:eval' => 'eval',
            'bf:compile' => 'compile',
            'bf:serve' => 'serve',
            'bf:route:list' => 'route:list',
            'bf:hello' => 'hello',
            '--version', '-V' => 'version',
            '--help', '-h' => 'help',
            default => $command,
        };

        $args = array_slice($argv, 2);

        try {
            return match ($command) {
                'run' => $this->runFile($args, $out, $err),
                'eval' => $this->evaluate($args, $out, $err),
                'compile' => $this->compile($args, $out, $err),
                'serve' => $this->serve($args, $out, $err),
                'route:list' => $this->routeList($args, $out, $err),
                'migrate' => $this->migrate($args, $out, $err),
                'migrate:rollback' => $this->migrateRollback($args, $out, $err),
                'migrate:status' => $this->migrateStatus($args, $out, $err),
                'migrate:fresh' => $this->migrateFresh($args, $out, $err),
                'db:seed' => $this->dbSeed($args, $out, $err),
                'make:migration' => $this->makeMigration($args, $out, $err),
                'make:model' => $this->makeModel($args, $out, $err),
                'make:controller' => $this->makeController($args, $out, $err),
                'make:middleware' => $this->makeMiddleware($args, $out, $err),
                'make:job' => $this->makeJob($args, $out, $err),
                'make:policy' => $this->makePolicy($args, $out, $err),
                'make:test' => $this->makeTest($args, $out, $err),
                'make:factory' => $this->makeFactory($args, $out, $err),
                'make:seeder' => $this->makeSeeder($args, $out, $err),
                'db:show' => $this->dbShow($args, $out, $err),
                'bf:repl' => $this->repl($args, $out, $err),
                'about' => $this->about($args, $out, $err),
                'queue:work' => $this->queueWork($args, $out, $err),
                'queue:failed' => $this->queueFailed($args, $out, $err),
                'queue:retry' => $this->queueRetry($args, $out, $err),
                'queue:flush' => $this->queueFlush($args, $out, $err),
                'queue:clear' => $this->queueClear($args, $out, $err),
                'queue:restart' => $this->queueRestart($args, $out, $err),
                'workflow:list' => $this->workflowList($args, $out, $err),
                'workflow:show' => $this->workflowShow($args, $out, $err),
                'workflow:resume' => $this->workflowResume($args, $out, $err),
                'workflow:cancel' => $this->workflowCancel($args, $out, $err),
                'schedule:run' => $this->scheduleRun($args, $out, $err),
                'schedule:list' => $this->scheduleList($args, $out, $err),
                'schedule:work' => $this->scheduleWork($args, $out, $err),
                'schedule:test' => $this->scheduleTest($args, $out, $err),
                'hello' => $this->hello($out),
                'version' => $this->version($out),
                'help' => $this->help($out),
                default => $this->customCommand($command, $args, $out, $err),
            };
        } catch (Throwable $e) {
            fwrite($err, 'Error: '.$e->getMessage().PHP_EOL);

            return 1;
        }
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function runFile(array $args, $out, $err): int
    {
        [$positional, $flags] = $this->parse($args);
        $file = $positional[0] ?? null;

        if ($file === null) {
            fwrite($err, 'Usage: brainfuck run <file> [--input=...] [--limit=...]'.PHP_EOL);

            return 1;
        }

        $program = Program::fromFile($this->path($file));
        $input = $this->stringFlag($flags, 'input', '');
        $limit = $this->intFlag($flags, 'limit', 10_000_000);

        $machine = new Machine(stepLimit: $limit);
        $output = $machine->execute($program, $input);

        $this->writeOutput($out, $output);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function evaluate(array $args, $out, $err): int
    {
        [$positional, $flags] = $this->parse($args);
        $code = $positional[0] ?? null;

        if ($code === null) {
            fwrite($err, 'Usage: brainfuck eval <code> [--input=...] [--limit=...]'.PHP_EOL);

            return 1;
        }

        $input = $this->stringFlag($flags, 'input', '');
        $limit = $this->intFlag($flags, 'limit', 10_000_000);

        $output = (new Machine(stepLimit: $limit))->run($code, $input);
        $this->writeOutput($out, $output);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function compile(array $args, $out, $err): int
    {
        [$positional, $flags] = $this->parse($args);
        $file = $positional[0] ?? null;

        if ($file === null) {
            fwrite($err, 'Usage: brainfuck compile <file> [--output=...]'.PHP_EOL);

            return 1;
        }

        $sourcePath = $this->path($file);
        $program = Program::fromFile($sourcePath);
        $optimized = (new Compiler())->optimize($program->code());

        $outputFile = $this->stringFlag($flags, 'output', '');

        if ($outputFile === '') {
            fwrite($out, $optimized.PHP_EOL);

            return 0;
        }

        $destination = $this->path($outputFile);
        $directory = dirname($destination);

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($destination, $optimized);

        $before = strlen($program->code());
        $after = strlen($optimized);
        $saved = $before === 0 ? 0 : (int) round((1 - $after / $before) * 100);

        fwrite($out, sprintf(
            'Compiled %s: %d -> %d bytes (%d%% smaller).%s',
            $program->name(),
            $before,
            $after,
            $saved,
            PHP_EOL,
        ));

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function serve(array $args, $out, $err): int
    {
        [, $flags] = $this->parse($args);
        $host = $this->stringFlag($flags, 'host', '127.0.0.1');
        $port = $this->intFlag($flags, 'port', 8000);
        $docroot = $this->path($this->stringFlag($flags, 'docroot', 'public'));

        if ($port < 1 || $port > 65535) {
            fwrite($err, 'Port must be between 1 and 65535.'.PHP_EOL);

            return 1;
        }

        if (! is_dir($docroot)) {
            fwrite($err, "Document root not found: {$docroot}".PHP_EOL);

            return 1;
        }

        fwrite($out, "Laravel Brainfuck development server: http://{$host}:{$port}".PHP_EOL);
        fwrite($out, 'Press Ctrl+C to stop. It will not miss you.'.PHP_EOL);

        $command = escapeshellarg(PHP_BINARY)
            .' -S '.escapeshellarg($host.':'.$port)
            .' -t '.escapeshellarg($docroot);

        passthru($command, $exitCode);

        return (int) $exitCode;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function routeList(array $args, $out, $err): int
    {
        $router = $this->applicationRouter();
        /** @var list<Route> $routes */
        $routes = $router->routes();

        if ($routes === []) {
            fwrite($out, 'No routes. Even the void has better routing.'.PHP_EOL);

            return 0;
        }

        $rows = [['Method', 'URI', 'Handler', 'Middleware']];

        foreach ($routes as $route) {
            $middleware = $route->middlewareList();
            $rows[] = [
                $route->method(),
                $route->uri(),
                $route->describeHandler(),
                $middleware === [] ? '-' : (string) count($middleware),
            ];
        }

        $this->writeTable($rows, $out);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function migrate(array $args, $out, $err): int
    {
        [, $flags] = $this->parse($args);
        $ran = $this->migrator()->migrate();

        if ($ran === []) {
            fwrite($out, 'Nothing to migrate. The database is already as surprised as we are.'.PHP_EOL);
        } else {
            foreach ($ran as $name) {
                fwrite($out, "Migrated: {$name}".PHP_EOL);
            }

            fwrite($out, sprintf('Ran %d migration(s).%s', count($ran), PHP_EOL));
        }

        if (($flags['seed'] ?? false) === true) {
            $this->runSeeder(null, $out);
        }

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function migrateRollback(array $args, $out, $err): int
    {
        [, $flags] = $this->parse($args);
        $steps = $this->intFlag($flags, 'step', 1);
        $rolledBack = $this->migrator()->rollback($steps);

        if ($rolledBack === []) {
            fwrite($out, 'Nothing to roll back. The tape is already blank.'.PHP_EOL);
        } else {
            foreach ($rolledBack as $name) {
                fwrite($out, "Rolled back: {$name}".PHP_EOL);
            }
        }

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function migrateStatus(array $args, $out, $err): int
    {
        $rows = [['Migration', 'Batch', 'Status']];

        foreach ($this->migrator()->status() as $migration) {
            $rows[] = [
                $migration['migration'],
                $migration['ran'] ? (string) $migration['batch'] : '-',
                $migration['ran'] ? 'Ran' : 'Pending',
            ];
        }

        $this->writeTable($rows, $out);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function migrateFresh(array $args, $out, $err): int
    {
        [, $flags] = $this->parse($args);
        $migrator = $this->migrator();
        $migrator->fresh();

        fwrite($out, 'Dropped every table and migrated from scratch.'.PHP_EOL);

        if (($flags['seed'] ?? false) === true) {
            $this->runSeeder(null, $out);
        }

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function dbSeed(array $args, $out, $err): int
    {
        [, $flags] = $this->parse($args);
        $class = $this->stringFlag($flags, 'class', 'Database\\Seeders\\DatabaseSeeder');

        $this->runSeeder($class, $out);

        return 0;
    }

    /** @param  resource  $out */
    private function runSeeder(?string $class, $out): void
    {
        $class ??= 'Database\\Seeders\\DatabaseSeeder';

        if (! class_exists($class)) {
            throw new \RuntimeException("Seeder [{$class}] does not exist. Run make:seeder first; oh wait.");
        }

        $seeder = new $class();

        if (! $seeder instanceof Seeder) {
            throw new \RuntimeException("Seeder [{$class}] must extend ".Seeder::class.'.');
        }

        $seeder->run();

        fwrite($out, "Seeded: {$class}".PHP_EOL);
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function makeMigration(array $args, $out, $err): int
    {
        [$positional] = $this->parse($args);
        $name = $positional[0] ?? null;

        if ($name === null) {
            fwrite($err, 'Usage: brainfuck make:migration create_posts_table'.PHP_EOL);

            return 1;
        }

        $name = Str::snake(basename($name, '.php'));
        $directory = $this->root.'/database/migrations';

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $path = $directory.'/'.date('Y_m_d_His')."_{$name}.php";
        $suffix = 1;

        while (is_file($path)) {
            $path = $directory.'/'.date('Y_m_d_His')."_{$name}_{$suffix}.php";
            $suffix++;
        }

        $table = null;

        if (preg_match('/^create_(.+)_table$/', $name, $matches) === 1) {
            $table = $matches[1];
        }

        $contents = $this->migrationStub($table, $name);
        file_put_contents($path, $contents);

        fwrite($out, 'Created Migration: '.$path.PHP_EOL);

        return 0;
    }

    private function migrationStub(?string $table, string $name): string
    {
        if ($table !== null) {
            return <<<PHP
<?php

declare(strict_types=1);

use Laravel\\Brainfuck\\Database\\Schema\\Blueprint;
use Laravel\\Brainfuck\\Database\\Schema\\Builder;

return new class {
    public function up(Builder \$schema): void
    {
        \$schema->create('{$table}', function (Blueprint \$table): void {
            \$table->id();
            \$table->timestamps();
        });
    }

    public function down(Builder \$schema): void
    {
        \$schema->dropIfExists('{$table}');
    }
};
PHP;
        }

        return <<<PHP
<?php

declare(strict_types=1);

use Laravel\\Brainfuck\\Database\\Schema\\Builder;

// Change the schema for: {$name}
return new class {
    public function up(Builder \$schema): void
    {
        // Add the forward change here.
    }

    public function down(Builder \$schema): void
    {
        // Reverse it here.
    }
};
PHP;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function makeModel(array $args, $out, $err): int
    {
        [$positional] = $this->parse($args);
        $name = $positional[0] ?? null;

        if ($name === null) {
            fwrite($err, 'Usage: brainfuck make:model Post'.PHP_EOL);

            return 1;
        }

        $class = Str::studly(Str::classBasename(str_replace('/', '\\', $name)));
        $directory = $this->root.'/app/Models';

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $path = $directory.'/'.$class.'.php';

        if (is_file($path)) {
            fwrite($err, "Model already exists: {$path}".PHP_EOL);

            return 1;
        }

        $table = Str::plural(Str::snake($class));
        $contents = <<<PHP
<?php

declare(strict_types=1);

namespace App\\Models;

use Laravel\\Brainfuck\\Database\\Model;

final class {$class} extends Model
{
    protected string \$table = '{$table}';
}
PHP;

        file_put_contents($path, $contents);
        fwrite($out, 'Created Model: '.$path.PHP_EOL);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function about(array $args, $out, $err): int
    {
        $application = $this->foundationApplication();
        $connection = $this->database()->connection();
        $default = $this->database()->getDefaultConnection();
        $database = $application->config()->get('database.connections.'.$default.'.database');

        $rows = [
            ['Application', $application->config()->get('app.name', 'Laravel Brainfuck')],
            ['Laravel Brainfuck', self::VERSION],
            ['Environment', $application->environment()],
            ['Debug', $application->isDebug() ? 'enabled' : 'disabled'],
            ['PHP', PHP_VERSION],
            ['Base path', $application->basePath()],
            ['Database driver', $connection->driver()],
            ['Database', is_string($database) ? $database : '-'],
            ['Tables', (string) count($connection->tables())],
        ];

        $this->writeTable($rows, $out);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function makeController(array $args, $out, $err): int
    {
        [$positional] = $this->parse($args);
        $name = $positional[0] ?? null;

        if ($name === null) {
            fwrite($err, 'Usage: brainfuck make:controller PostController'.PHP_EOL);

            return 1;
        }

        $class = $this->stubName($name, 'Controller');

        return $this->createStub('app/Http/Controllers/'.$class.'.php', <<<PHP
<?php

declare(strict_types=1);

namespace App\\Http\\Controllers;

use Laravel\\Brainfuck\\Http\\Request;
use Laravel\\Brainfuck\\Http\\Response;

final class {$class}
{
    public function index(Request \$request): Response
    {
        return Response::text('{$class} is alive.');
    }
}
PHP, $out);
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function makeMiddleware(array $args, $out, $err): int
    {
        [$positional] = $this->parse($args);
        $name = $positional[0] ?? null;

        if ($name === null) {
            fwrite($err, 'Usage: brainfuck make:middleware EnsureToken'.PHP_EOL);

            return 1;
        }

        $class = $this->stubName($name, '');

        return $this->createStub('app/Http/Middleware/'.$class.'.php', <<<PHP
<?php

declare(strict_types=1);

namespace App\\Http\\Middleware;

use Closure;
use Laravel\\Brainfuck\\Http\\Request;
use Laravel\\Brainfuck\\Http\\Response;

final class {$class}
{
    public function handle(Request \$request, Closure \$next): Response
    {
        return \$next(\$request);
    }
}
PHP, $out);
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function makeJob(array $args, $out, $err): int
    {
        [$positional] = $this->parse($args);
        $name = $positional[0] ?? null;

        if ($name === null) {
            fwrite($err, 'Usage: brainfuck make:job SendDigest'.PHP_EOL);

            return 1;
        }

        $class = $this->stubName($name, '');

        return $this->createStub('app/Jobs/'.$class.'.php', <<<PHP
<?php

declare(strict_types=1);

namespace App\\Jobs;

use Laravel\\Brainfuck\\Queue\\Job;

final class {$class} implements Job
{
    public function __construct()
    {
    }

    public function handle(): void
    {
        // Do the work.
    }
}
PHP, $out);
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function makePolicy(array $args, $out, $err): int
    {
        [$positional] = $this->parse($args);
        $name = $positional[0] ?? null;

        if ($name === null) {
            fwrite($err, 'Usage: brainfuck make:policy PostPolicy'.PHP_EOL);

            return 1;
        }

        $class = $this->stubName($name, 'Policy');

        return $this->createStub('app/Policies/'.$class.'.php', <<<PHP
<?php

declare(strict_types=1);

namespace App\\Policies;

final class {$class}
{
    public function view(object \$user, object \$model): bool
    {
        return true;
    }

    public function update(object \$user, object \$model): bool
    {
        return false;
    }

    public function delete(object \$user, object \$model): bool
    {
        return false;
    }
}
PHP, $out);
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function makeTest(array $args, $out, $err): int
    {
        [$positional] = $this->parse($args);
        $name = $positional[0] ?? null;

        if ($name === null) {
            fwrite($err, 'Usage: brainfuck make:test PostTest'.PHP_EOL);

            return 1;
        }

        $class = $this->stubName($name, 'Test');

        return $this->createStub('tests/Feature/'.$class.'.php', <<<PHP
<?php

declare(strict_types=1);

namespace Laravel\\Brainfuck\\Tests\\Feature;

use Laravel\\Brainfuck\\Http\\Response;
use Laravel\\Brainfuck\\Http\\Router;
use Laravel\\Brainfuck\\Testing\\TestCase;

final class {$class} extends TestCase
{
    protected function routes(Router \$router): void
    {
        \$router->get('/', static fn (): Response => Response::text('ok'));
    }

    public function testItWorks(): void
    {
        \$this->get('/')->assertOk()->assertSee('ok');
    }
}
PHP, $out);
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function makeFactory(array $args, $out, $err): int
    {
        [$positional] = $this->parse($args);
        $name = $positional[0] ?? null;

        if ($name === null) {
            fwrite($err, 'Usage: brainfuck make:factory PostFactory'.PHP_EOL);

            return 1;
        }

        $class = $this->stubName($name, 'Factory');
        $model = substr($class, 0, -strlen('Factory'));

        return $this->createStub('database/factories/'.$class.'.php', <<<PHP
<?php

declare(strict_types=1);

namespace Database\\Factories;

use App\\Models\\{$model};
use Laravel\\Brainfuck\\Database\\Factory;

final class {$class} extends Factory
{
    protected string \$model = {$model}::class;

    public function definition(): array
    {
        return [];
    }
}
PHP, $out);
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function makeSeeder(array $args, $out, $err): int
    {
        [$positional] = $this->parse($args);
        $name = $positional[0] ?? null;

        if ($name === null) {
            fwrite($err, 'Usage: brainfuck make:seeder UserSeeder'.PHP_EOL);

            return 1;
        }

        $class = $this->stubName($name, 'Seeder');

        return $this->createStub('database/seeders/'.$class.'.php', <<<PHP
<?php

declare(strict_types=1);

namespace Database\\Seeders;

use Laravel\\Brainfuck\\Database\\Seeder;

final class {$class} extends Seeder
{
    public function run(): void
    {
    }
}
PHP, $out);
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function dbShow(array $args, $out, $err): int
    {
        $connection = $this->database()->connection();
        $tables = $connection->tables();

        if ($tables === []) {
            fwrite($out, 'No tables. Run migrate first.'.PHP_EOL);

            return 0;
        }

        $rows = [['Table', 'Rows']];

        foreach ($tables as $table) {
            $rows[] = [$table, (string) $connection->table($table)->count()];
        }

        fwrite($out, 'Connection: '.$connection->driver().PHP_EOL);
        $this->writeTable($rows, $out);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function repl(array $args, $out, $err): int
    {
        $input = defined('STDIN') ? STDIN : fopen('php://stdin', 'r');

        if ($input === false) {
            throw new RuntimeException('Unable to read standard input.');
        }

        return (new Repl())->run($input, $out);
    }

    private function stubName(string $name, string $suffix): string
    {
        $class = Str::studly(Str::classBasename(str_replace('/', '\\', $name)));

        if ($suffix !== '' && ! str_ends_with($class, $suffix)) {
            $class .= $suffix;
        }

        return $class;
    }

    /** @param  resource  $out */
    private function createStub(string $relativePath, string $contents, $out): int
    {
        $path = $this->root.'/'.$relativePath;

        if (is_file($path)) {
            fwrite($out, 'Already exists: '.$path.PHP_EOL);

            return 1;
        }

        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException("Unable to create the directory [{$directory}].");
        }

        file_put_contents($path, rtrim($contents).PHP_EOL);
        fwrite($out, 'Created: '.$path.PHP_EOL);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function queueWork(array $args, $out, $err): int
    {
        [, $flags] = $this->parse($args);

        $queue = $this->stringFlag($flags, 'queue', 'default');
        $once = $this->boolFlag($flags, 'once');
        $maxJobs = $once ? 1 : $this->intFlag($flags, 'max-jobs', 0);
        $sleep = $this->intFlag($flags, 'sleep', 1);
        $tries = $this->intFlag($flags, 'tries', 0);
        $timeout = $this->intFlag($flags, 'timeout', 60);
        $memory = $this->intFlag($flags, 'memory', 128);
        $backoff = $this->intFlag($flags, 'backoff', 1);
        $stopWhenEmpty = $once || $this->boolFlag($flags, 'stop-when-empty');

        $manager = $this->queueManager();

        fwrite($out, sprintf(
            'Queue worker: connection [%s], queue [%s], timeout [%s], tries [%s].%s',
            $manager->defaultConnection(),
            $queue,
            $timeout > 0 ? $timeout.'s' : 'none',
            $tries > 0 ? (string) $tries : 'job payload',
            PHP_EOL,
        ));

        $worker = new Worker(
            $manager,
            $manager->failed(),
            backoff: $backoff,
            restart: $this->restartSignal(),
            reporter: function (string $status, QueueJob $job, ?Throwable $exception) use ($out, $err): void {
                $time = date('H:i:s');
                $name = $job->displayName();
                $attempt = $job->attempts();

                if ($status === 'processed') {
                    fwrite($out, sprintf('[%s] Processed: %s (attempt %d).%s', $time, $name, $attempt, PHP_EOL));

                    return;
                }

                if ($status === 'failed') {
                    fwrite($err, sprintf(
                        '[%s] Failed: %s (attempt %d): %s%s',
                        $time,
                        $name,
                        $attempt,
                        $exception?->getMessage() ?? 'unknown error',
                        PHP_EOL,
                    ));

                    return;
                }

                if ($status === 'released' || $status === 'timeout') {
                    fwrite($out, sprintf(
                        '[%s] %s: %s (attempt %d): %s%s',
                        $time,
                        $status === 'timeout' ? 'Timed out' : 'Released',
                        $name,
                        $attempt,
                        $exception?->getMessage() ?? '',
                        PHP_EOL,
                    ));

                    return;
                }

                if ($status === 'error') {
                    fwrite($err, sprintf(
                        '[%s] Failure hook error for %s: %s%s',
                        $time,
                        $name,
                        $exception?->getMessage() ?? '',
                        PHP_EOL,
                    ));
                }
            },
        );

        $processed = $worker->work($queue, $maxJobs, $sleep, $tries, $stopWhenEmpty, $timeout, $memory);

        fwrite($out, sprintf('Processed %d job(s).%s', $processed, PHP_EOL));

        if ($worker->stoppedForMemory()) {
            fwrite($err, sprintf('Worker stopped after reaching its %d MB memory limit.%s', $memory, PHP_EOL));

            return Worker::EXIT_MEMORY;
        }

        return Worker::EXIT_SUCCESS;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function queueFailed(array $args, $out, $err): int
    {
        $jobs = $this->queueManager()->failed()->all();

        if ($jobs === []) {
            fwrite($out, 'No failed jobs. The tape is clean.'.PHP_EOL);

            return 0;
        }

        $rows = [['ID', 'Queue', 'Job', 'Failed at', 'Error']];

        foreach ($jobs as $failed) {
            $payload = $failed->getAttribute('payload');
            $payload = is_array($payload) ? $payload : [];
            $display = $payload['displayName'] ?? 'Job';
            $at = $failed->getAttribute('failed_at');
            $exception = $failed->getAttribute('exception');

            $rows[] = [
                (string) $failed->getKey(),
                (string) $failed->getAttribute('queue'),
                is_string($display) ? $display : 'Job',
                is_numeric($at) ? date('Y-m-d H:i:s', (int) $at) : '-',
                $this->truncate(is_string($exception) ? $exception : '-', 60),
            ];
        }

        $this->writeTable($rows, $out);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function queueRetry(array $args, $out, $err): int
    {
        [$positional, $flags] = $this->parse($args);
        $manager = $this->queueManager();
        $repository = $manager->failed();

        if ($this->boolFlag($flags, 'all')) {
            $count = 0;

            foreach ($repository->all() as $failed) {
                if ($repository->retry($failed, $manager)) {
                    $count++;
                }
            }

            fwrite($out, sprintf('Retried %d failed job(s).%s', $count, PHP_EOL));

            return 0;
        }

        $id = $positional[0] ?? null;

        if ($id === null) {
            fwrite($err, 'Usage: brainfuck queue:retry <id> [--all]'.PHP_EOL);

            return 1;
        }

        $failed = $repository->find($id);

        if ($failed === null) {
            fwrite($err, "No failed job matches [{$id}].".PHP_EOL);

            return 1;
        }

        if (! $repository->retry($failed, $manager)) {
            fwrite($err, "Unable to retry [{$id}]: its payload is not readable.".PHP_EOL);

            return 1;
        }

        fwrite($out, "Retried [{$id}].".PHP_EOL);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function queueFlush(array $args, $out, $err): int
    {
        $count = $this->queueManager()->failed()->flush();

        fwrite($out, sprintf('Flushed %d failed job(s).%s', $count, PHP_EOL));

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function queueClear(array $args, $out, $err): int
    {
        [, $flags] = $this->parse($args);
        $queue = $this->stringFlag($flags, 'queue', 'default');
        $count = $this->queueManager()->clear($queue);

        fwrite($out, sprintf('Cleared %d job(s) from the [%s] queue.%s', $count, $queue, PHP_EOL));

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function queueRestart(array $args, $out, $err): int
    {
        $cache = $this->foundationApplication()->make(CacheManager::class);

        if (! $cache instanceof CacheManager) {
            throw new RuntimeException('The cache manager could not be resolved.');
        }

        $at = RestartSignal::trigger($cache->store());

        fwrite($out, sprintf('Broadcast the queue restart signal at %s.%s', date('Y-m-d H:i:s', $at), PHP_EOL));

        return 0;
    }

    private function queueManager(): QueueManager
    {
        $manager = $this->foundationApplication()->make(QueueManager::class);

        if (! $manager instanceof QueueManager) {
            throw new RuntimeException('The queue manager could not be resolved.');
        }

        return $manager;
    }

    private function restartSignal(): ?RestartSignal
    {
        $cache = $this->foundationApplication()->make(CacheManager::class);

        if (! $cache instanceof CacheManager) {
            return null;
        }

        return new RestartSignal($cache->store(), time());
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function workflowList(array $args, $out, $err): int
    {
        [, $flags] = $this->parse($args);
        $executions = $this->workflowManager()->all($this->intFlag($flags, 'limit', 25));

        if ($executions === []) {
            fwrite($out, 'No workflow runs. Nothing is in flight.'.PHP_EOL);

            return 0;
        }

        $rows = [['ID', 'Workflow', 'Status', 'Step', 'Updated']];

        foreach ($executions as $execution) {
            $rows[] = [
                (string) $execution->getKey(),
                $execution->workflowClass(),
                (string) $execution->getAttribute('status'),
                (string) $execution->step(),
                (string) $execution->getAttribute('updated_at'),
            ];
        }

        $this->writeTable($rows, $out);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function workflowShow(array $args, $out, $err): int
    {
        [$positional] = $this->parse($args);
        $id = $positional[0] ?? null;

        if ($id === null) {
            fwrite($err, 'Usage: brainfuck workflow:show <id>'.PHP_EOL);

            return 1;
        }

        $execution = $this->workflowManager()->findById($id);

        if ($execution === null) {
            fwrite($err, "No workflow execution matches [{$id}].".PHP_EOL);

            return 1;
        }

        $input = json_encode($execution->getAttribute('input'), JSON_UNESCAPED_SLASHES);
        $outputs = json_encode($execution->outputs(), JSON_UNESCAPED_SLASHES);
        $finished = $execution->getAttribute('finished_at');

        $rows = [
            ['ID', (string) $execution->getKey()],
            ['Workflow', $execution->workflowClass()],
            ['Status', (string) $execution->getAttribute('status')],
            ['Step', (string) $execution->step()],
            ['Available at', date('Y-m-d H:i:s', (int) $execution->getAttribute('available_at'))],
            ['Created', (string) $execution->getAttribute('created_at')],
            ['Updated', (string) $execution->getAttribute('updated_at')],
            ['Finished', is_string($finished) && $finished !== '' ? $finished : '-'],
            ['Error', (string) ($execution->getAttribute('error') ?? '-')],
            ['Input', $input === false ? '{}' : $input],
            ['Outputs', $outputs === false ? '{}' : $outputs],
        ];

        $this->writeTable($rows, $out);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function workflowResume(array $args, $out, $err): int
    {
        [, $flags] = $this->parse($args);
        $stale = $this->intFlag($flags, 'stale', 60);
        $resumed = $this->workflowManager()->resume($stale);

        fwrite($out, sprintf(
            'Resumed %d workflow run(s) stalled for more than %d second(s).%s',
            $resumed,
            $stale,
            PHP_EOL,
        ));

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function workflowCancel(array $args, $out, $err): int
    {
        [$positional] = $this->parse($args);
        $id = $positional[0] ?? null;

        if ($id === null) {
            fwrite($err, 'Usage: brainfuck workflow:cancel <id>'.PHP_EOL);

            return 1;
        }

        if (! $this->workflowManager()->cancel($id)) {
            fwrite($err, "No running workflow execution matches [{$id}].".PHP_EOL);

            return 1;
        }

        fwrite($out, "Cancelled [{$id}].".PHP_EOL);

        return 0;
    }

    private function workflowManager(): WorkflowManager
    {
        $manager = $this->foundationApplication()->make(WorkflowManager::class);

        if (! $manager instanceof WorkflowManager) {
            throw new RuntimeException('The workflow manager could not be resolved.');
        }

        return $manager;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function scheduleRun(array $args, $out, $err): int
    {
        $runner = $this->scheduleRunner();
        $clock = new DateTimeImmutable('now', $this->scheduleTimezone($runner));
        $results = $runner->run($this->applicationSchedule(), $clock);

        if ($results === []) {
            fwrite($out, 'No scheduled tasks are due.'.PHP_EOL);

            return 0;
        }

        return $this->reportScheduleResults($results, $out, $err, $clock);
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function scheduleList(array $args, $out, $err): int
    {
        $runner = $this->scheduleRunner();
        $schedule = $this->applicationSchedule();
        $now = new DateTimeImmutable('now', $this->scheduleTimezone($runner));

        if ($schedule->events() === []) {
            fwrite($out, 'No scheduled events. The calendar is blank.'.PHP_EOL);

            return 0;
        }

        $rows = [['Expression', 'Task', 'Next due', 'Lock']];

        foreach ($schedule->events() as $event) {
            $next = $event->nextRun($now, $runner->timezone());

            $rows[] = [
                $event->expressionString(),
                $event->summary(),
                $next === null ? 'never' : $next->format('Y-m-d H:i T'),
                $event->lockName() === null ? '-' : 'yes',
            ];
        }

        $this->writeTable($rows, $out);

        return 0;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function scheduleWork(array $args, $out, $err): int
    {
        [, $flags] = $this->parse($args);
        $cycles = $this->intFlag($flags, 'max-cycles', 0);
        $interval = max(1, $this->intFlag($flags, 'interval', 60));

        $runner = $this->scheduleRunner();
        $schedule = $this->applicationSchedule();
        $timezone = $this->scheduleTimezone($runner);

        fwrite($out, sprintf(
            'Schedule worker started (timezone %s). Press Ctrl+C to stop.%s',
            $timezone->getName(),
            PHP_EOL,
        ));

        $stop = false;

        if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            $handler = static function () use (&$stop): void {
                $stop = true;
            };
            pcntl_signal(SIGTERM, $handler);
            pcntl_signal(SIGINT, $handler);
        }

        $exitCode = 0;

        try {
            for ($cycle = 0; $cycles === 0 || $cycle < $cycles; $cycle++) {
                if ($stop) {
                    break;
                }

                $now = new DateTimeImmutable('now', $timezone);
                $results = $runner->run($schedule, $now);

                if ($results !== [] && $this->reportScheduleResults($results, $out, $err, $now) !== 0) {
                    $exitCode = 1;
                }

                if ($cycles > 0 && $cycle + 1 >= $cycles) {
                    break;
                }

                $wait = $interval === 60 ? 60 - (int) $now->format('s') : $interval;
                sleep(max(1, $wait));
            }
        } finally {
            if (function_exists('pcntl_signal')) {
                pcntl_signal(SIGTERM, SIG_DFL);
                pcntl_signal(SIGINT, SIG_DFL);
            }
        }

        return $exitCode;
    }

    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function scheduleTest(array $args, $out, $err): int
    {
        [$positional] = $this->parse($args);
        $number = $positional[0] ?? null;

        if ($number === null || preg_match('/^\d+$/', $number) !== 1) {
            fwrite($err, 'Usage: brainfuck schedule:test <number>'.PHP_EOL);

            return 1;
        }

        $events = $this->applicationSchedule()->events();
        $position = (int) $number;

        if ($position < 1 || ! isset($events[$position - 1])) {
            fwrite($err, "No scheduled task with number [{$number}]. Run schedule:list first.".PHP_EOL);

            return 1;
        }

        $runner = $this->scheduleRunner();
        $clock = new DateTimeImmutable('now', $this->scheduleTimezone($runner));

        return $this->reportScheduleResults([$runner->runNow($events[$position - 1])], $out, $err, $clock);
    }

    /**
     * @param  list<TaskResult>  $results
     * @param  resource  $out
     * @param  resource  $err
     */
    private function reportScheduleResults(array $results, $out, $err, DateTimeImmutable $clock): int
    {
        $failed = false;

        foreach ($results as $result) {
            $time = $clock->format('H:i:s');

            if ($result->status === TaskResult::STATUS_SKIPPED) {
                fwrite($out, sprintf('[%s] Skipped: %s (%s)%s', $time, $result->description, $result->output, PHP_EOL));

                continue;
            }

            if ($result->succeeded()) {
                fwrite($out, sprintf('[%s] Ran: %s (%.0f ms)%s', $time, $result->description, $result->duration * 1000, PHP_EOL));

                if ($result->output !== '') {
                    fwrite($out, '  '.$result->output.PHP_EOL);
                }

                continue;
            }

            $failed = true;
            fwrite($err, sprintf('[%s] Failed: %s (exit %d)%s', $time, $result->description, $result->exitCode, PHP_EOL));

            if ($result->output !== '') {
                fwrite($err, '  '.$result->output.PHP_EOL);
            }
        }

        return $failed ? 1 : 0;
    }

    private function scheduleRunner(): ScheduleRunner
    {
        return new ScheduleRunner($this->foundationApplication());
    }

    private function applicationSchedule(): Schedule
    {
        $path = $this->root.'/app/schedule.php';

        if (! is_file($path)) {
            return new Schedule();
        }

        $schedule = (static function (string $schedulePath): mixed {
            return require $schedulePath;
        })($path);

        if (! $schedule instanceof Schedule) {
            throw new RuntimeException('app/schedule.php must return a Schedule instance.');
        }

        return $schedule;
    }

    private function scheduleTimezone(ScheduleRunner $runner): DateTimeZone
    {
        return new DateTimeZone($runner->timezone() ?? date_default_timezone_get());
    }

    private function truncate(string $value, int $limit): string
    {
        if (strlen($value) <= $limit) {
            return $value;
        }

        return substr($value, 0, $limit - 3).'...';
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  resource  $out
     */
    private function writeTable(array $rows, $out): void
    {
        $widths = [];

        foreach ($rows as $row) {
            foreach ($row as $index => $cell) {
                $widths[$index] = max($widths[$index] ?? 0, strlen($cell));
            }
        }

        foreach ($rows as $row) {
            $line = [];

            foreach ($row as $index => $cell) {
                $line[] = str_pad($cell, $widths[$index]);
            }

            fwrite($out, rtrim(implode('  ', $line)).PHP_EOL);
        }
    }

    private function foundationApplication(): FoundationApplication
    {
        $application = FoundationApplication::instance();

        if ($application === null) {
            throw new \RuntimeException('The application has not been bootstrapped.');
        }

        return $application;
    }

    private function migrator(): Migrator
    {
        $application = $this->foundationApplication();

        return new Migrator(
            $this->database()->connection(),
            $application->basePath('database/migrations'),
        );
    }

    private function database(): DatabaseManager
    {
        return $this->foundationApplication()->db();
    }

    /** @param  resource  $out */
    private function hello($out): int
    {
        fwrite($out, Bf::run(Bf::echo('Hello, Brainfuck!')).PHP_EOL);

        return 0;
    }

    /** @param  resource  $out */
    private function version($out): int
    {
        fwrite($out, 'Laravel Brainfuck '.self::VERSION.PHP_EOL);

        return 0;
    }

    /** @param  resource  $out */
    private function help($out): int
    {
        fwrite($out, sprintf(<<<'HELP'
Laravel Brainfuck %s
Batteries included. Sanity optional.

Usage:
  brainfuck <command> [arguments] [options]

Commands:
  run <file>          Run a Brainfuck program
  eval <code>         Run inline Brainfuck
  compile <file>      Optimize a program
  serve               Serve the demo application
  route:list          List application routes
  migrate             Run pending migrations
  migrate:rollback    Roll back the last batch
  migrate:status      Show migration status
  migrate:fresh       Drop all tables and migrate
  db:seed             Run database seeders
  make:migration      Create a migration file
  make:model          Create a model
  make:controller     Create a controller
  make:middleware     Create a middleware
  make:job            Create a job
  make:policy         Create a policy
  make:test           Create a feature test
  make:factory        Create a model factory
  make:seeder         Create a seeder
  db:show             List tables and row counts
  bf:repl             A Brainfuck REPL
  queue:work          Process queued jobs
  queue:failed        List failed jobs
  queue:retry         Re-push failed jobs
  queue:flush         Delete all failed jobs
  queue:clear         Delete pending jobs on a queue
  queue:restart       Tell running workers to restart
  workflow:list       List workflow runs
  workflow:show       Show one workflow run
  workflow:resume     Re-dispatch stalled workflow runs
  workflow:cancel     Cancel a running workflow
  schedule:run        Run the scheduled tasks that are due
  schedule:list       List scheduled tasks and their next run
  schedule:work       Run the scheduler in the foreground
  schedule:test <n>   Run one scheduled task now
  about               Show application details
  hello               A small demonstration
  version             Show the version
  help                Show this help

Aliases: bf:run, bf:eval, bf:compile, bf:serve, bf:route:list, bf:hello

Options:
  --input=<text>      Input bytes for run/eval
  --limit=<steps>     Step limit (default: 10,000,000)
  --output=<file>     Destination for compile
  --host=<host>       Server host (default: 127.0.0.1)
  --port=<port>       Server port (default: 8000)
  --docroot=<dir>     Server document root (default: public)
  --step=<n>          Batches to roll back (default: 1)
  --seed              Seed after migrating
  --class=<name>      Seeder class for db:seed
  --queue=<name>      Queue name (default: default)
  --once              Process a single job and stop
  --max-jobs=<n>      Stop after this many jobs (default: no limit)
  --sleep=<seconds>   Wait between empty polls (default: 1)
  --tries=<n>         Override each job's max attempts (default: payload)
  --timeout=<seconds> Job timeout (default: 60, 0 disables)
  --memory=<mb>       Restart the worker above this memory use (default: 128)
  --backoff=<seconds> Base delay before a retry (default: 1)
  --stop-when-empty   Stop as soon as the queue is empty
  --all               Apply a queue command to every failed job
  --stale=<seconds>   Age before workflow:resume re-dispatches a run (default: 60)
  --limit=<n>         Rows returned by workflow:list (default: 25)
  --max-cycles=<n>    Cycles for schedule:work; 0 runs forever (default: 0)
  --interval=<secs>   Seconds between schedule:work cycles (default: 60)

Every other byte is a comment. You are welcome.
HELP, self::VERSION).PHP_EOL);

        $applicationCommands = array_keys($this->applicationCommands());

        if ($applicationCommands !== []) {
            fwrite($out, PHP_EOL.'Application commands:'.PHP_EOL);

            foreach ($applicationCommands as $name) {
                fwrite($out, '  '.$name.PHP_EOL);
            }
        }

        return 0;
    }

    /**
     * Dispatch a command registered by the application in app/commands.php.
     *
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    private function customCommand(string $command, array $args, $out, $err): int
    {
        $handler = $this->applicationCommands()[$command] ?? null;

        if ($handler === null) {
            return $this->unknown($command, $err);
        }

        $code = $handler($args, $out, $err);

        return is_int($code) ? $code : 0;
    }

    /**
     * Commands the application adds: app/commands.php returns name => callable.
     *
     * @return array<string, callable>
     */
    private function applicationCommands(): array
    {
        $path = $this->root.'/app/commands.php';

        if (! is_file($path)) {
            return [];
        }

        $commands = (static function (string $commandsPath): mixed {
            return require $commandsPath;
        })($path);

        if (! is_array($commands)) {
            throw new RuntimeException('app/commands.php must return an array of commands.');
        }

        $registered = [];

        foreach ($commands as $name => $handler) {
            if (! is_string($name) || $name === '' || ! is_callable($handler)) {
                throw new RuntimeException('app/commands.php must map command names to callables.');
            }

            $registered[$name] = $handler;
        }

        return $registered;
    }

    /** @param  resource  $err */
    private function unknown(string $command, $err): int
    {
        fwrite($err, "Unknown command [{$command}]. Run 'brainfuck help'. It is the only thing here that is not Turing-complete.".PHP_EOL);

        return 1;
    }

    private function applicationRouter(): Router
    {
        $path = $this->root.'/app/routes.php';

        if (! is_file($path)) {
            throw new \RuntimeException("Application routes not found: {$path}");
        }

        $router = (static function (string $appPath): mixed {
            return require $appPath;
        })($path);

        if (! $router instanceof Router) {
            throw new \RuntimeException('app/routes.php must return a Router instance.');
        }

        return $router;
    }

    /**
     * @param  list<string>  $args
     * @return array{0: list<string>, 1: array<string, string|bool>}
     */
    private function parse(array $args): array
    {
        $positional = [];
        $flags = [];

        foreach ($args as $argument) {
            if ($argument === '--') {
                continue;
            }

            if (str_starts_with($argument, '--')) {
                $option = substr($argument, 2);

                if (str_contains($option, '=')) {
                    [$key, $value] = explode('=', $option, 2);
                    $flags[$key] = $value;
                } else {
                    $flags[$option] = true;
                }

                continue;
            }

            $positional[] = $argument;
        }

        return [$positional, $flags];
    }

    /** @param  array<string, string|bool>  $flags */
    private function stringFlag(array $flags, string $key, string $default): string
    {
        $value = $flags[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    /** @param  array<string, string|bool>  $flags */
    private function intFlag(array $flags, string $key, int $default): int
    {
        $value = $flags[$key] ?? null;

        if (! is_string($value) || ! is_numeric($value)) {
            return $default;
        }

        return (int) $value;
    }

    /** @param  array<string, string|bool>  $flags */
    private function boolFlag(array $flags, string $key): bool
    {
        return ($flags[$key] ?? false) === true;
    }

    private function path(string $path): string
    {
        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1) {
            return $path;
        }

        return $this->root.'/'.$path;
    }

    /** @param  resource  $out */
    private function writeOutput($out, string $output): void
    {
        fwrite($out, $output);

        if ($output !== '' && ! str_ends_with($output, PHP_EOL)) {
            fwrite($out, PHP_EOL);
        }
    }
}
