<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use App\Models\User;
use Laravel\Brainfuck\Auth\Social\Provider;
use Laravel\Brainfuck\Auth\Social\SocialManager;
use Laravel\Brainfuck\Auth\Social\SocialUser;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Kernel;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class SocialFlowTest extends TestCase
{
    private string $basePath = '';

    private Application $app;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-social-flow-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database', 0777, true);

        file_put_contents($this->basePath.'/config/app.php', <<<'PHP'
<?php

return [
    'name' => 'Social Flow Test',
    'env' => 'testing',
    'debug' => true,
    'url' => 'https://app.test',
    'key' => 'flow-key',
];
PHP);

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
            $this->basePath.'/config/auth.php',
            "<?php\n\nreturn ".var_export([
                'defaults' => ['guard' => 'web', 'passwords' => 'users', 'provider' => 'users'],
                'guards' => [
                    'web' => ['driver' => 'session', 'provider' => 'users'],
                ],
                'providers' => [
                    'users' => ['driver' => 'eloquent', 'model' => User::class],
                ],
                'remember' => 576000,
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/session.php',
            "<?php\n\nreturn ".var_export([
                'driver' => 'file',
                'lifetime' => 120,
                'path' => $this->basePath.'/storage/framework/sessions',
                'cookie' => 'brainfuck_session',
                'secure' => false,
                'http_only' => true,
                'same_site' => 'Lax',
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/hashing.php',
            "<?php\n\nreturn ".var_export([
                'driver' => 'bcrypt',
                'bcrypt' => ['rounds' => 4],
            ], true).";\n",
        );

        $this->app = new Application($this->basePath);
        $this->app->db()->schema()->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('remember_token')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();
        Env::reset();

        if ($this->basePath !== '') {
            $this->deleteDirectory($this->basePath);
        }
    }

    public function testTheFullRedirectCallbackAndDashboardFlow(): void
    {
        $manager = $this->app->make(SocialManager::class);
        self::assertInstanceOf(SocialManager::class, $manager);
        $manager->extend('flow', static fn (): Provider => new FlowProvider());

        $start = $this->dispatch('GET', '/auth/flow/redirect');

        self::assertSame(302, $start->status());
        $location = $start->header('Location');
        self::assertIsString($location);
        self::assertStringStartsWith('https://provider.test/authorize?', $location);

        $query = [];
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $state = $query['state'] ?? null;
        self::assertIsString($state);
        self::assertNotSame('', $state);

        $cookie = $start->cookie('brainfuck_session');
        self::assertNotNull($cookie);

        $callback = $this->dispatch(
            'GET',
            '/auth/flow/callback?code=good-code&state='.rawurlencode($state),
            ['Cookie' => 'brainfuck_session='.$cookie->value()],
        );

        self::assertSame(302, $callback->status());
        self::assertSame('/dashboard', $callback->header('Location'));

        $sessionCookie = $callback->cookie('brainfuck_session');
        self::assertNotNull($sessionCookie);

        $dashboard = $this->dispatch(
            'GET',
            '/dashboard',
            ['Cookie' => 'brainfuck_session='.$sessionCookie->value()],
        );

        self::assertSame(200, $dashboard->status());
        self::assertStringContainsString('flow@example.test', $dashboard->body());
        self::assertStringContainsString('Flow User', $dashboard->body());
        self::assertStringContainsString('Verified', $dashboard->body());

        $user = User::query()->where('email', 'flow@example.test')->first();
        self::assertInstanceOf(User::class, $user);
        self::assertTrue($user->hasVerifiedEmail());
    }

    public function testTheExistingAccountIsLinkedAndSignedIn(): void
    {
        $existing = User::create([
            'name' => 'Known Person',
            'email' => 'flow@example.test',
            'password' => 'not-used',
        ]);

        $manager = $this->app->make(SocialManager::class);
        self::assertInstanceOf(SocialManager::class, $manager);
        $manager->extend('flow', static fn (): Provider => new FlowProvider());

        $start = $this->dispatch('GET', '/auth/flow/redirect');
        $cookie = $start->cookie('brainfuck_session');
        self::assertNotNull($cookie);
        $state = $this->stateFrom($start);

        $callback = $this->dispatch(
            'GET',
            '/auth/flow/callback?code=good-code&state='.rawurlencode($state),
            ['Cookie' => 'brainfuck_session='.$cookie->value()],
        );

        self::assertSame(302, $callback->status());
        self::assertSame(1, User::query()->count());

        $fresh = User::find($existing->getKey());
        self::assertInstanceOf(User::class, $fresh);
        self::assertTrue($fresh->hasVerifiedEmail());
    }

    public function testStateMismatchAndProviderErrorsAreRejected(): void
    {
        $manager = $this->app->make(SocialManager::class);
        self::assertInstanceOf(SocialManager::class, $manager);
        $manager->extend('flow', static fn (): Provider => new FlowProvider());

        $start = $this->dispatch('GET', '/auth/flow/redirect');
        $cookie = $start->cookie('brainfuck_session');
        self::assertNotNull($cookie);

        $mismatch = $this->dispatch(
            'GET',
            '/auth/flow/callback?code=good-code&state=wrong',
            ['Cookie' => 'brainfuck_session='.$cookie->value()],
        );
        self::assertSame(400, $mismatch->status());
        self::assertStringContainsString('state did not match', $mismatch->body());

        $start = $this->dispatch('GET', '/auth/flow/redirect');
        $cookie = $start->cookie('brainfuck_session');
        self::assertNotNull($cookie);
        $state = $this->stateFrom($start);

        $denied = $this->dispatch(
            'GET',
            '/auth/flow/callback?error=access_denied&error_description=User+said+no&state='.rawurlencode($state),
            ['Cookie' => 'brainfuck_session='.$cookie->value()],
        );
        self::assertSame(400, $denied->status());
        self::assertStringContainsString('User said no', $denied->body());
    }

    public function testUnknownProvidersRenderA503Page(): void
    {
        $response = $this->dispatch('GET', '/auth/myspace/redirect');

        self::assertSame(503, $response->status());
        self::assertStringContainsString('not supported', $response->body());
    }

    /** @param array<string, string> $headers */
    private function dispatch(string $method, string $uri, array $headers = []): Response
    {
        return (new Kernel($this->router(), debug: true))->handle(
            Request::create($method, $uri, $headers),
        );
    }

    private function stateFrom(Response $response): string
    {
        $location = $response->header('Location');
        self::assertIsString($location);
        $query = [];
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $state = $query['state'] ?? null;
        self::assertIsString($state);

        return $state;
    }

    private function router(): Router
    {
        $router = require dirname(__DIR__, 2).'/app/routes.php';

        self::assertInstanceOf(Router::class, $router);

        return $router;
    }

    private function deleteDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $items = scandir($path) ?: [];

        foreach ($items as $item) {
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

final class FlowProvider implements Provider
{
    public function name(): string
    {
        return 'flow';
    }

    public function configured(): bool
    {
        return true;
    }

    public function redirectUrl(string $state = ''): string
    {
        return 'https://provider.test/authorize?state='.rawurlencode($state);
    }

    public function userFromCode(string $code): SocialUser
    {
        if ($code !== 'good-code') {
            throw new \Laravel\Brainfuck\Auth\Social\SocialAuthenticationException('The flow code was rejected.');
        }

        return new SocialUser(
            id: 'flow-1',
            nickname: 'flow',
            name: 'Flow User',
            email: 'flow@example.test',
            avatar: 'https://provider.test/avatar.png',
        );
    }

    public function userFromToken(string $token): SocialUser
    {
        return $this->userFromCode('good-code');
    }
}
