<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Foundation;

use Laravel\Brainfuck\Config\Repository;
use Laravel\Brainfuck\Auth\Access\Gate;
use Laravel\Brainfuck\Auth\AuthManager;
use Laravel\Brainfuck\Auth\Passwords\PasswordBrokerManager;
use Laravel\Brainfuck\Auth\Social\SocialManager;
use Laravel\Brainfuck\Auth\Verification\EmailVerificationManager;
use Laravel\Brainfuck\Broadcasting\BroadcastManager;
use Laravel\Brainfuck\Broadcasting\FileBroadcaster;
use Laravel\Brainfuck\Cache\CacheManager;
use Laravel\Brainfuck\Database\Connection;
use Laravel\Brainfuck\Database\DatabaseManager;
use Laravel\Brainfuck\Database\Schema\Builder as SchemaBuilder;
use Laravel\Brainfuck\Events\EventDispatcher;
use Laravel\Brainfuck\Filesystem\FilesystemManager;
use Laravel\Brainfuck\Hashing\Hasher;
use Laravel\Brainfuck\Http\Client\Client as HttpClient;
use Laravel\Brainfuck\Http\Client\StreamTransport;
use Laravel\Brainfuck\Http\CookieJar;
use Laravel\Brainfuck\Http\UrlSigner;
use Laravel\Brainfuck\Mail\MailManager;
use Laravel\Brainfuck\Notifications\NotificationSender;
use Laravel\Brainfuck\Queue\QueueManager;
use Laravel\Brainfuck\Session\FileHandler;
use Laravel\Brainfuck\Session\Handler;
use Laravel\Brainfuck\Session\Manager as SessionManager;
use Laravel\Brainfuck\Support\Container;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Workflow\WorkflowManager;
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

        $this->container->singleton(CookieJar::class, fn (): CookieJar => new CookieJar());
        $this->container->singleton(SessionManager::class, fn (): SessionManager => $this->createSessionManager());
        $this->container->bind(Handler::class, fn (): Handler => $this->sessionManager()->handler());
        $this->container->singleton(Hasher::class, fn (): Hasher => $this->createHasher());
        $this->container->singleton(AuthManager::class, fn (): AuthManager => new AuthManager($this));
        $this->container->singleton(PasswordBrokerManager::class, fn (): PasswordBrokerManager => new PasswordBrokerManager($this));
        $this->container->singleton(EmailVerificationManager::class, fn (): EmailVerificationManager => new EmailVerificationManager($this));
        $this->container->singleton(Gate::class, fn (): Gate => new Gate($this));
        $this->container->singleton(CacheManager::class, fn (): CacheManager => new CacheManager($this));
        $this->container->singleton(FilesystemManager::class, fn (): FilesystemManager => new FilesystemManager($this));
        $this->container->singleton(MailManager::class, fn (): MailManager => new MailManager($this));
        $this->container->singleton(NotificationSender::class, function (): NotificationSender {
            $mail = $this->make(MailManager::class);

            if (! $mail instanceof MailManager) {
                throw new RuntimeException('The mail manager could not be resolved.');
            }

            $queue = $this->make(QueueManager::class);

            return new NotificationSender($mail, $queue instanceof QueueManager ? $queue : null);
        });
        $this->container->singleton(UrlSigner::class, function (): UrlSigner {
            $key = $this->config->get('app.key', '');

            return new UrlSigner(is_string($key) ? $key : '');
        });
        $this->container->singleton(HttpClient::class, function (): HttpClient {
            $timeout = $this->config->get('http.timeout', 30);

            return new HttpClient(new StreamTransport(is_int($timeout) ? $timeout : 30));
        });
        $this->container->singleton(SocialManager::class, function (): SocialManager {
            $http = $this->make(HttpClient::class);

            if (! $http instanceof HttpClient) {
                throw new RuntimeException('The HTTP client could not be resolved.');
            }

            return new SocialManager($http);
        });
        $this->container->singleton(QueueManager::class, fn (): QueueManager => new QueueManager($this));
        $this->container->singleton(WorkflowManager::class, fn (): WorkflowManager => new WorkflowManager($this));
        $this->container->singleton(BroadcastManager::class, function (): BroadcastManager {
            $config = $this->config->get('broadcasting', []);
            $config = is_array($config) ? $config : [];

            $path = $config['path'] ?? null;
            $path = is_string($path) && $path !== '' ? $path : $this->basePath('storage/framework/broadcast');

            $timeout = $config['sse_timeout'] ?? 15;
            $poll = $config['poll_ms'] ?? 100;

            return new BroadcastManager(
                new FileBroadcaster($path),
                is_int($timeout) && $timeout >= 0 ? $timeout : 15,
                is_int($poll) && $poll > 0 ? $poll : 100,
            );
        });
        $this->container->singleton(EventDispatcher::class, function (): EventDispatcher {
            $broadcaster = $this->make(BroadcastManager::class);

            return new EventDispatcher($this, $broadcaster instanceof BroadcastManager ? $broadcaster : null);
        });

        Facade::setApplication($this);

        $this->loadEventListeners();
    }

    private function loadEventListeners(): void
    {
        $path = $this->basePath('app/events.php');

        if (! is_file($path)) {
            return;
        }

        $register = (static function (string $eventsPath): mixed {
            return require $eventsPath;
        })($path);

        if (! is_callable($register)) {
            throw new RuntimeException('app/events.php must return a callable that receives the event dispatcher.');
        }

        $dispatcher = $this->make(EventDispatcher::class);

        if (! $dispatcher instanceof EventDispatcher) {
            throw new RuntimeException('The event dispatcher could not be resolved.');
        }

        $register($dispatcher);
    }

    public function sessionManager(): SessionManager
    {
        $manager = $this->container->make(SessionManager::class);

        if (! $manager instanceof SessionManager) {
            throw new RuntimeException('The session manager could not be resolved.');
        }

        return $manager;
    }

    private function createSessionManager(): SessionManager
    {
        $config = $this->config->get('session', []);

        if (! is_array($config)) {
            $config = [];
        }

        $path = $config['path'] ?? null;
        $path = is_string($path) && $path !== '' ? $path : $this->basePath('storage/framework/sessions');

        $lifetime = $config['lifetime'] ?? 120;
        $lifetime = is_int($lifetime) && $lifetime > 0 ? $lifetime : 120;

        $cookie = $config['cookie'] ?? 'brainfuck_session';
        $cookie = is_string($cookie) && $cookie !== '' ? $cookie : 'brainfuck_session';

        $domain = $config['domain'] ?? '';
        $domain = is_string($domain) ? $domain : '';

        $sameSite = $config['same_site'] ?? 'Lax';
        $sameSite = is_string($sameSite) && $sameSite !== '' ? $sameSite : 'Lax';

        $secure = (bool) ($config['secure'] ?? false);
        $httpOnly = (bool) ($config['http_only'] ?? true);

        return new SessionManager(
            new FileHandler($path, $lifetime * 60),
            $cookie,
            $lifetime * 60,
            '/',
            $domain,
            $secure,
            $httpOnly,
            $sameSite,
        );
    }

    private function createHasher(): Hasher
    {
        $config = $this->config->get('hashing', []);

        if (! is_array($config)) {
            $config = [];
        }

        $driver = $config['driver'] ?? 'bcrypt';
        $driver = is_string($driver) ? strtolower($driver) : 'bcrypt';

        if ($driver === 'argon2id' && defined('PASSWORD_ARGON2ID')) {
            $argon = $config['argon'] ?? [];
            $argon = is_array($argon) ? $argon : [];

            $memory = $argon['memory'] ?? 65536;
            $time = $argon['time'] ?? 4;
            $threads = $argon['threads'] ?? 1;

            return new Hasher('argon2id', [
                'memory_cost' => is_int($memory) ? $memory : 65536,
                'time_cost' => is_int($time) ? $time : 4,
                'threads' => is_int($threads) ? $threads : 1,
            ]);
        }

        $bcrypt = $config['bcrypt'] ?? [];
        $bcrypt = is_array($bcrypt) ? $bcrypt : [];
        $rounds = $bcrypt['rounds'] ?? 12;

        return new Hasher('bcrypt', ['cost' => is_int($rounds) ? $rounds : 12]);
    }
}
