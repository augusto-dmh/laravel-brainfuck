<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Foundation;

use Laravel\Brainfuck\Config\Repository;
use Laravel\Brainfuck\Database\Connection;
use Laravel\Brainfuck\Database\DatabaseManager;
use Laravel\Brainfuck\Database\Schema\Builder as SchemaBuilder;
use Laravel\Brainfuck\Support\Container;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Facade;
use RuntimeException;

/**
 * The host application: paths, configuration, the container and the default
 * database. Brainfuck programs run inside this runtime.
 */
final class Application
{
    private static ?self $instance = null;

    private readonly Container $container;

    private readonly Repository $config;

    public function __construct(private readonly string $basePath)
    {
        $this->container = new Container();
        $this->config = new Repository();

        self::$instance = $this;

        $this->container->instance(self::class, $this);
        $this->container->instance('app', $this);
        $this->container->instance(Container::class, $this->container);
        $this->container->instance(Repository::class, $this->config);
        $this->container->instance('config', $this->config);

        $this->bootstrap();
    }

    public static function instance(): ?self
    {
        return self::$instance;
    }

    public static function flush(): void
    {
        self::$instance = null;
    }

    public function basePath(string $path = ''): string
    {
        $base = rtrim($this->basePath, '/\\');

        if ($path === '') {
            return $base;
        }

        return $base.'/'.ltrim($path, '/\\');
    }

    public function config(): Repository
    {
        return $this->config;
    }

    public function container(): Container
    {
        return $this->container;
    }

    public function make(string $abstract): mixed
    {
        return $this->container->make($abstract);
    }

    public function bind(string $abstract, \Closure|string|null $concrete = null, bool $shared = false): void
    {
        $this->container->bind($abstract, $concrete, $shared);
    }

    public function singleton(string $abstract, \Closure|string|null $concrete = null): void
    {
        $this->container->singleton($abstract, $concrete);
    }

    public function setInstance(string $abstract, mixed $instance): mixed
    {
        return $this->container->instance($abstract, $instance);
    }

    public function db(): DatabaseManager
    {
        $manager = $this->container->make(DatabaseManager::class);

        if (! $manager instanceof DatabaseManager) {
            throw new RuntimeException('The database manager could not be resolved.');
        }

        return $manager;
    }

    public function environment(): string
    {
        $environment = $this->config->get('app.env', 'production');

        return is_string($environment) ? $environment : 'production';
    }

    public function isLocal(): bool
    {
        return in_array($this->environment(), ['local', 'testing'], true);
    }

    public function isDebug(): bool
    {
        return (bool) $this->config->get('app.debug', false);
    }

    private function bootstrap(): void
    {
        Env::load($this->basePath('.env'));

        $configDirectory = $this->basePath('config');

        if (is_dir($configDirectory)) {
            $this->config->load($configDirectory);
        }

        $this->config->set(
            'app.name',
            $this->config->get('app.name', 'Laravel Brainfuck'),
        );
        $this->config->set(
            'app.env',
            $this->config->get('app.env', Env::get('APP_ENV', 'production')),
        );
        $this->config->set(
            'app.debug',
            (bool) $this->config->get('app.debug', Env::bool('APP_DEBUG', false)),
        );
        $this->config->set(
            'app.url',
            $this->config->get('app.url', Env::get('APP_URL', 'http://localhost')),
        );

        if (! $this->config->has('database.default')) {
            $this->config->set('database', [
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => [
                        'driver' => 'sqlite',
                        'database' => $this->basePath('database/database.sqlite'),
                    ],
                ],
            ]);
        }

        $this->container->singleton(DatabaseManager::class, function (): DatabaseManager {
            $config = $this->config->get('database', []);

            return new DatabaseManager(is_array($config) ? $config : []);
        });

        $this->container->singleton('db', fn (Container $container) => $container->make(DatabaseManager::class));
        $this->container->bind(Connection::class, fn () => $this->db()->connection());
        $this->container->bind(SchemaBuilder::class, fn () => $this->db()->schema());
        $this->container->singleton('db.schema', fn () => $this->db()->schema());

        Facade::setApplication($this);
    }
}
