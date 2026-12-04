<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use App\Models\User;
use Laravel\Brainfuck\Auth\Access\AuthorizationException;
use Laravel\Brainfuck\Auth\Access\Gate;
use Laravel\Brainfuck\Auth\AuthManager;
use Laravel\Brainfuck\Auth\EloquentUserProvider;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Hashing\Hasher;
use Laravel\Brainfuck\Http\CookieJar;
use Laravel\Brainfuck\Http\Middleware\Authenticate;
use Laravel\Brainfuck\Http\Middleware\RedirectIfAuthenticated;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Session\Manager as SessionManager;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class AuthTest extends TestCase
{
    private string $basePath = '';

    private Application $app;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-auth-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database', 0777, true);

        file_put_contents($this->basePath.'/config/app.php', <<<'PHP'
<?php

return [
    'name' => 'Auth Test',
    'env' => 'testing',
    'debug' => true,
    'url' => 'http://localhost',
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
                'defaults' => ['guard' => 'web', 'passwords' => 'users'],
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

        $this->app->db()->schema()->create('users', function (\Laravel\Brainfuck\Database\Schema\Blueprint $table): void {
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

    public function testProviderRetrievesAndValidatesUsers(): void
    {
        $user = $this->createUser('demo@example.com', 'password');
        $provider = $this->provider();

        self::assertSame($user->getKey(), $provider->retrieveById($user->getAuthIdentifier())?->getAuthIdentifier());
        self::assertNull($provider->retrieveById(9999));
        self::assertSame($user->getKey(), $provider->retrieveByCredentials(['email' => 'demo@example.com'])?->getAuthIdentifier());
        self::assertNull($provider->retrieveByCredentials(['email' => 'missing@example.com']));

        self::assertTrue($provider->validateCredentials($user, ['email' => 'demo@example.com', 'password' => 'password']));
        self::assertFalse($provider->validateCredentials($user, ['email' => 'demo@example.com', 'password' => 'wrong']));
        self::assertFalse($provider->validateCredentials($user, ['email' => 'demo@example.com']));
    }

    public function testRememberTokensAreStoredHashed(): void
    {
        $user = $this->createUser('remember@example.com', 'password');
        $provider = $this->provider();

        $provider->updateRememberToken($user, 'plain-token');

        $stored = User::query()->where('email', 'remember@example.com')->first();
        self::assertNotNull($stored);
        self::assertSame(hash('sha256', 'plain-token'), $stored->getRememberToken());
        self::assertSame($user->getKey(), $provider->retrieveByToken($user->getAuthIdentifier(), 'plain-token')?->getAuthIdentifier());
        self::assertNull($provider->retrieveByToken($user->getAuthIdentifier(), 'wrong-token'));

        $provider->updateRememberToken($user, null);
        self::assertNull(User::query()->where('email', 'remember@example.com')->first()?->getRememberToken());
    }

    public function testHashingUsesTheConfiguredDriver(): void
    {
        $hasher = $this->app->make(Hasher::class);

        self::assertInstanceOf(Hasher::class, $hasher);
        self::assertSame('bcrypt', $hasher->algorithm());
        self::assertTrue($hasher->check('secret', $hasher->make('secret')));
    }

    public function testAttemptLoginAndLogoutFlow(): void
    {
        $user = $this->createUser('guard@example.com', 'password');
        $request = $this->requestWithSession();
        $auth = $this->authFor($request);

        self::assertTrue($auth->guest());
        self::assertFalse($auth->attempt(['email' => 'guard@example.com', 'password' => 'wrong']));
        self::assertTrue($auth->guest());

        self::assertTrue($auth->attempt(['email' => 'guard@example.com', 'password' => 'password']));
        self::assertTrue($auth->check());
        self::assertSame($user->getKey(), $auth->id());

        $resolved = $auth->user();
        self::assertInstanceOf(User::class, $resolved);
        self::assertSame('guard@example.com', $resolved->email);

        $auth->logout();

        self::assertTrue($auth->guest());
        self::assertNull($auth->user());
        self::assertNull($request->session()->get($auth->guard()->sessionKey()));
    }

    public function testLoginRegeneratesTheSessionId(): void
    {
        $this->createUser('rotate@example.com', 'password');
        $request = $this->requestWithSession();
        $auth = $this->authFor($request);

        $before = $request->session()->id();
        $auth->attempt(['email' => 'rotate@example.com', 'password' => 'password']);

        self::assertNotSame($before, $request->session()->id());
        self::assertTrue($auth->check());
    }

    public function testRememberMeCookieAuthenticatesTheNextRequest(): void
    {
        $user = $this->createUser('cookie@example.com', 'password');
        $request = $this->requestWithSession();
        $auth = $this->authFor($request);
        $guard = $auth->guard();

        self::assertTrue($guard->attempt(['email' => 'cookie@example.com', 'password' => 'password'], true));
        self::assertFalse($guard->viaRemember());

        $cookies = $this->app->make(CookieJar::class);
        self::assertInstanceOf(CookieJar::class, $cookies);

        $remember = null;

        foreach ($cookies->queued() as $cookie) {
            if ($cookie->name() === $guard->rememberCookieName()) {
                $remember = $cookie;
            }
        }

        self::assertNotNull($remember);
        self::assertStringContainsString($user->getKey().'|', $remember->value());

        $this->app->make(CookieJar::class)->flush();

        $nextRequest = Request::create('GET', '/', [
            'Cookie' => $guard->rememberCookieName().'='.urlencode($remember->value()),
        ]);
        $nextRequest->setSession($this->app->make(SessionManager::class)->start($nextRequest));
        $this->bindRequest($nextRequest);

        $nextAuth = $this->app->make(AuthManager::class);
        self::assertInstanceOf(AuthManager::class, $nextAuth);

        $nextGuard = $nextAuth->guard();
        self::assertTrue($nextGuard->check());
        self::assertSame($user->getKey(), $nextGuard->id());
        self::assertTrue($nextGuard->viaRemember());

        $nextGuard->logout();
        self::assertNull(User::query()->where('email', 'cookie@example.com')->first()?->getRememberToken());
    }

    public function testInvalidRememberCookieIsIgnored(): void
    {
        $request = Request::create('GET', '/', ['Cookie' => 'remember_web_bogus=garbage']);
        $request->setSession($this->app->make(SessionManager::class)->start($request));
        $this->bindRequest($request);

        $auth = $this->app->make(AuthManager::class);
        self::assertInstanceOf(AuthManager::class, $auth);
        self::assertTrue($auth->guest());
    }

    public function testGateClosuresPoliciesAndAuthorizationException(): void
    {
        $gate = $this->app->make(Gate::class);
        self::assertInstanceOf(Gate::class, $gate);

        $this->authFor($this->requestWithSession());

        $owner = $this->createUser('owner@example.com', 'password');
        $stranger = $this->createUser('stranger@example.com', 'password');
        $document = new TestDocument($owner->getAuthIdentifier());

        $gate->define('viewTape', static fn (User $user, TestDocument $doc): bool => $user->getAuthIdentifier() === $doc->ownerId);

        self::assertTrue($gate->forUser($owner)->allows('viewTape', $document));
        self::assertFalse($gate->forUser($stranger)->allows('viewTape', $document));
        self::assertTrue($gate->forUser($stranger)->denies('viewTape', $document));
        self::assertFalse($gate->forUser(null)->allows('viewTape', $document));

        $gate->policy(TestDocument::class, TestDocumentPolicy::class);

        self::assertTrue($gate->forUser($owner)->allows('update', $document));
        self::assertFalse($gate->forUser($stranger)->allows('update', $document));
        self::assertTrue($gate->forUser($stranger)->allows('inspect', $document));

        try {
            $gate->forUserAuthorize($stranger, 'update', $document);
            self::fail('Expected an authorization exception.');
        } catch (AuthorizationException $exception) {
            self::assertSame('update', $exception->ability());
            self::assertSame($document, $exception->subject());
        }

        $gate->forUserAuthorize($owner, 'update', $document);
        self::assertTrue(true);
    }

    public function testGateAnyAndNone(): void
    {
        $gate = $this->app->make(Gate::class);
        self::assertInstanceOf(Gate::class, $gate);

        $gate->define('read', static fn (): bool => true);
        $gate->define('write', static fn (): bool => false);

        $user = $this->createUser('abilities@example.com', 'password');
        $scoped = $gate->forUser($user);

        self::assertTrue($scoped->any(['write', 'read']));
        self::assertFalse($scoped->any(['write']));
        self::assertTrue($scoped->none(['write']));
        self::assertFalse($scoped->none(['read']));
    }

    public function testAuthenticateMiddlewareRedirectsGuestsAndLetsUsersThrough(): void
    {
        $this->createUser('middleware@example.com', 'password');
        $request = $this->requestWithSession();
        $this->bindRequest($request);

        $response = (new Authenticate())->handle($request, static fn (Request $request): Response => Response::text('ok'));

        self::assertSame(302, $response->status());
        self::assertSame('/login', $response->header('Location'));
        self::assertSame('/', $request->session()->get('url.intended'));

        $auth = $this->authFor($request);
        self::assertTrue($auth->attempt(['email' => 'middleware@example.com', 'password' => 'password']));

        $response = (new Authenticate())->handle($request, static fn (Request $request): Response => Response::text('ok'));

        self::assertSame(200, $response->status());
        self::assertSame('ok', $response->body());
    }

    public function testAuthenticateReturnsUnauthorizedForJson(): void
    {
        $request = $this->requestWithSession(['Accept' => 'application/json']);
        $this->bindRequest($request);

        $response = (new Authenticate())->handle($request, static fn (Request $request): Response => Response::text('ok'));

        self::assertSame(401, $response->status());
        self::assertSame('application/json', $response->header('Content-Type'));
    }

    public function testRedirectIfAuthenticatedSendsUsersToTheDashboard(): void
    {
        $this->createUser('guest@example.com', 'password');
        $request = $this->requestWithSession();
        $this->bindRequest($request);

        $response = (new RedirectIfAuthenticated())->handle($request, static fn (Request $request): Response => Response::text('form'));
        self::assertSame('form', $response->body());

        $auth = $this->authFor($request);
        self::assertTrue($auth->attempt(['email' => 'guest@example.com', 'password' => 'password']));

        $response = (new RedirectIfAuthenticated())->handle($request, static fn (Request $request): Response => Response::text('form'));
        self::assertSame(302, $response->status());
        self::assertSame('/dashboard', $response->header('Location'));
    }

    private function provider(): EloquentUserProvider
    {
        $user = new User();
        $hasher = $this->app->make(Hasher::class);
        self::assertInstanceOf(Hasher::class, $hasher);

        return new EloquentUserProvider($user, $hasher);
    }

    private function authFor(Request $request): AuthManager
    {
        $this->bindRequest($request);

        $auth = $this->app->make(AuthManager::class);
        self::assertInstanceOf(AuthManager::class, $auth);

        return $auth;
    }

    private function bindRequest(Request $request): void
    {
        $this->app->setInstance(Request::class, $request);
    }

    private function createUser(string $email, string $password): User
    {
        $hasher = $this->app->make(Hasher::class);
        self::assertInstanceOf(Hasher::class, $hasher);

        return User::create([
            'name' => 'Test User',
            'email' => $email,
            'password' => $hasher->make($password),
        ]);
    }

    /**
     * @param array<string, string> $headers
     */
    private function requestWithSession(array $headers = []): Request
    {
        $request = Request::create('GET', '/', $headers);
        $store = $this->app->make(SessionManager::class)->start($request);
        $request->setSession($store);

        return $request;
    }

    private function deleteDirectory(string $path): void
    {
        $items = scandir($path);

        if ($items === false) {
            return;
        }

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

final class TestDocument
{
    public function __construct(public readonly int|string $ownerId)
    {
    }
}

final class TestDocumentPolicy
{
    public function before(User $user): ?bool
    {
        return null;
    }

    public function update(User $user, TestDocument $document): bool
    {
        return $user->getAuthIdentifier() === $document->ownerId;
    }

    public function inspect(User $user): bool
    {
        return true;
    }
}
