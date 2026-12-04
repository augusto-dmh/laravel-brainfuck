<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Console;

use Laravel\Brainfuck\Bf;
use Laravel\Brainfuck\Compiler;
use Laravel\Brainfuck\Database\DatabaseManager;
use Laravel\Brainfuck\Database\Migrations\Migrator;
use Laravel\Brainfuck\Database\Seeder;
use Laravel\Brainfuck\Foundation\Application as FoundationApplication;
use Laravel\Brainfuck\Http\Route;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Machine;
use Laravel\Brainfuck\Program;
use Laravel\Brainfuck\Support\Str;
use RuntimeException;
use Throwable;

final class Application
{
    public const VERSION = '0.4.0';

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
                'about' => $this->about($args, $out, $err),
                'hello' => $this->hello($out),
                'version' => $this->version($out),
                'help' => $this->help($out),
                default => $this->unknown($command, $err),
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
        fwrite($out, <<<'HELP'
Laravel Brainfuck 0.1.0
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

Every other byte is a comment. You are welcome.
HELP
        );

        return 0;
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
