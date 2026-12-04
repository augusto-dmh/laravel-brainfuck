<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Support\Facades\App;
use Laravel\Brainfuck\Support\Facades\Config;
use Laravel\Brainfuck\Support\Facades\DB;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Support\Env;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    private string $basePath = '';

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();
        Env::reset();

        if ($this->basePath !== '') {
            @unlink($this->basePath.'/.env');
            @unlink($this->basePath.'/config/app.php');
            @unlink($this->basePath.'/config/database.php');
            @rmdir($this->basePath.'/config');
            @rmdir($this->basePath);
        }
    }

    public function testBootstrapsConfigEnvAndPaths(): void
    {
        $base = $this->basePath = sys_get_temp_dir().'/bf-app-'.bin2hex(random_bytes(4));
        mkdir($base.'/config', 0777, true);

        file_put_contents($base.'/.env', "APP_ENV=testing\nAPP_DEBUG=true\n");
        file_put_contents($base.'/config/app.php', <<<'PHP'
<?php

use Laravel\Brainfuck\Support\Env;

return [
    'name' => Env::get('APP_NAME', 'Test App'),
    'env' => Env::get('APP_ENV', 'production'),
    'debug' => Env::bool('APP_DEBUG', false),
    'url' => 'http://localhost',
];
PHP);
        file_put_contents($base.'/config/database.php', <<<'PHP'
<?php

return [
    'default' => 'sqlite',
    'connections' => [
        'sqlite' => ['driver' => 'sqlite', 'database' => ':memory:'],
    ],
];
PHP);

        $application = new Application($base);

        self::assertSame('Test App', $application->config()->get('app.name'));
        self::assertSame('testing', $application->environment());
        self::assertTrue($application->isDebug());
        self::assertSame($base.'/storage/logs', $application->basePath('storage/logs'));
        self::assertSame($base.'/storage/logs', storage_path('logs'));

        self::assertSame('Test App', config('app.name'));
        self::assertSame('fallback', config('missing.key', 'fallback'));
        self::assertSame($application, app());
        self::assertSame($application, App::make(Application::class));

        self::assertSame('sqlite', DB::connection()->driver());
        self::assertSame('sqlite', $application->db()->getDefaultConnection());
        self::assertSame([], $application->db()->connection()->tables());
    }

    public function testMissingConfigUsesSensibleDefaults(): void
    {
        $base = $this->basePath = sys_get_temp_dir().'/bf-app-'.bin2hex(random_bytes(4));
        mkdir($base, 0777, true);

        $application = new Application($base);

        self::assertSame('Laravel Brainfuck', $application->config()->get('app.name'));
        self::assertSame('production', $application->environment());
        self::assertFalse($application->isDebug());
        self::assertSame('sqlite', $application->config()->get('database.default'));
    }
}
