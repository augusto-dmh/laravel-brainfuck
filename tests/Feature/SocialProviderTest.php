<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use InvalidArgumentException;
use Laravel\Brainfuck\Auth\Social\Provider;
use Laravel\Brainfuck\Auth\Social\Providers\GithubProvider;
use Laravel\Brainfuck\Auth\Social\Providers\GoogleProvider;
use Laravel\Brainfuck\Auth\Social\SocialAuthenticationException;
use Laravel\Brainfuck\Auth\Social\SocialManager;
use Laravel\Brainfuck\Auth\Social\SocialUser;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Client\Client;
use Laravel\Brainfuck\Http\Client\RequestException;
use Laravel\Brainfuck\Http\Client\Transport;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Support\Facades\Social;
use PHPUnit\Framework\TestCase;

final class SocialProviderTest extends TestCase
{
    private string $basePath = '';

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-social-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);

        file_put_contents($this->basePath.'/config/app.php', <<<'PHP'
<?php

return [
    'name' => 'Social Test',
    'env' => 'testing',
    'debug' => true,
    'url' => 'https://app.test',
];
PHP);

        file_put_contents($this->basePath.'/config/services.php', <<<'PHP'
<?php

return [
    'default' => 'github',
    'github' => [
        'client_id' => 'github-id',
        'client_secret' => 'github-secret',
        'redirect' => 'https://app.test/auth/github/callback',
    ],
    'google' => [
        'client_id' => 'google-id',
        'client_secret' => 'google-secret',
        'redirect' => 'https://app.test/auth/google/callback',
    ],
];
PHP);
    }

    protected function tearDown(): void
    {
        Facade::flush();
        Application::flush();

        $this->deleteDirectory($this->basePath);
    }

    public function testGithubRedirectUrlCarriesTheOAuthParameters(): void
    {
        $driver = $this->github(new SocialFakeTransport());

        $url = $driver->redirectUrl('state-123');
        $parts = parse_url($url);
        self::assertIsArray($parts);
        $query = [];
        parse_str($parts['query'] ?? '', $query);

        self::assertSame('https://github.com/login/oauth/authorize', $parts['scheme'].'://'.$parts['host'].$parts['path']);
        self::assertSame('github-id', $query['client_id'] ?? null);
        self::assertSame('https://app.test/auth/github/callback', $query['redirect_uri'] ?? null);
        self::assertSame('code', $query['response_type'] ?? null);
        self::assertSame('read:user user:email', $query['scope'] ?? null);
        self::assertSame('state-123', $query['state'] ?? null);
        self::assertTrue($driver->configured());
    }

    public function testUnconfiguredDriversRefuseToRedirect(): void
    {
        $driver = new GithubProvider(new Client(new SocialFakeTransport()), ['client_id' => '', 'client_secret' => '', 'redirect' => '']);

        self::assertFalse($driver->configured());

        $this->expectException(SocialAuthenticationException::class);
        $driver->redirectUrl();
    }

    public function testGithubExchangesTheCodeAndMapsTheProfile(): void
    {
        $transport = new SocialFakeTransport();
        $transport->pushJson(200, ['access_token' => 'gh-token', 'token_type' => 'bearer']);
        $transport->pushJson(200, [
            'id' => 42,
            'login' => 'augusto',
            'name' => 'Augusto Henriques',
            'email' => 'augusto@example.test',
            'avatar_url' => 'https://avatars.test/a.png',
        ]);

        $user = $this->github($transport)->userFromCode('code-1');

        self::assertCount(2, $transport->requests);

        $tokenRequest = $transport->requests[0];
        self::assertSame('POST', $tokenRequest['method']);
        self::assertSame('https://github.com/login/oauth/access_token', $tokenRequest['url']);
        self::assertSame('application/json', $tokenRequest['headers']['Accept'] ?? null);
        self::assertStringContainsString('grant_type=authorization_code', $tokenRequest['body']);
        self::assertStringContainsString('code=code-1', $tokenRequest['body']);
        self::assertStringContainsString('client_id=github-id', $tokenRequest['body']);
        self::assertStringContainsString('client_secret=github-secret', $tokenRequest['body']);

        $profileRequest = $transport->requests[1];
        self::assertSame('GET', $profileRequest['method']);
        self::assertSame('https://api.github.com/user', $profileRequest['url']);
        self::assertSame('Bearer gh-token', $profileRequest['headers']['Authorization'] ?? null);

        self::assertSame('42', $user->id);
        self::assertSame('augusto', $user->nickname);
        self::assertSame('Augusto Henriques', $user->name);
        self::assertSame('augusto@example.test', $user->email);
        self::assertSame('https://avatars.test/a.png', $user->avatar);
        self::assertSame(42, $user->raw['id'] ?? null);
    }

    public function testGithubFallsBackToTheVerifiedEmailEndpoint(): void
    {
        $transport = new SocialFakeTransport();
        $transport->pushJson(200, ['id' => 7, 'login' => 'private', 'name' => null, 'email' => null]);
        $transport->pushJson(200, [
            ['email' => 'old@example.test', 'primary' => false, 'verified' => true],
            ['email' => 'primary@example.test', 'primary' => true, 'verified' => true],
        ]);

        $user = $this->github($transport)->userFromToken('gh-token');

        self::assertSame('primary@example.test', $user->email);
        self::assertSame('private', $user->name);
        self::assertSame('https://api.github.com/user/emails', $transport->requests[1]['url'] ?? null);
    }

    public function testGithubRejectsAccountsWithoutAVerifiedEmail(): void
    {
        $transport = new SocialFakeTransport();
        $transport->pushJson(200, ['id' => 7, 'login' => 'private', 'email' => null]);
        $transport->pushJson(200, [['email' => 'unverified@example.test', 'primary' => true, 'verified' => false]]);

        $this->expectException(SocialAuthenticationException::class);
        $this->github($transport)->userFromToken('gh-token');
    }

    public function testGoogleMapsTheUserInfoEndpoint(): void
    {
        $transport = new SocialFakeTransport();
        $transport->pushJson(200, ['access_token' => 'google-token']);
        $transport->pushJson(200, [
            'sub' => 'google-1',
            'name' => 'Tape Person',
            'email' => 'person@example.test',
            'picture' => 'https://photos.test/p.png',
        ]);

        $driver = new GoogleProvider(new Client($transport), [
            'client_id' => 'google-id',
            'client_secret' => 'google-secret',
            'redirect' => 'https://app.test/auth/google/callback',
        ]);

        self::assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $driver->redirectUrl('s'));

        $user = $driver->userFromCode('google-code');

        self::assertSame('google-1', $user->id);
        self::assertSame('person', $user->nickname);
        self::assertSame('Tape Person', $user->name);
        self::assertSame('person@example.test', $user->email);
        self::assertSame('https://www.googleapis.com/oauth2/v3/userinfo', $transport->requests[1]['url'] ?? null);
    }

    public function testOAuthErrorPayloadsAndHttpFailuresAreReported(): void
    {
        $transport = new SocialFakeTransport();
        $transport->pushJson(200, ['error' => 'bad_verification_code', 'error_description' => 'The code expired.']);

        try {
            $this->github($transport)->userFromCode('expired');
            self::fail('Expected a social authentication exception.');
        } catch (SocialAuthenticationException $exception) {
            self::assertStringContainsString('The code expired.', $exception->getMessage());
        }

        $transport = new SocialFakeTransport();
        $transport->pushJson(200, ['token_type' => 'bearer']);

        $this->expectException(SocialAuthenticationException::class);
        $this->github($transport)->userFromCode('no-token');
    }

    public function testHttpFailuresSurfaceAsRequestExceptions(): void
    {
        $transport = new SocialFakeTransport();
        $transport->pushJson(400, ['error' => 'invalid_grant']);

        $this->expectException(RequestException::class);
        $this->github($transport)->userFromCode('bad');
    }

    public function testManagerResolvesDriversAndSupportsCustomFactories(): void
    {
        new Application($this->basePath);

        $manager = app()->make(SocialManager::class);
        self::assertInstanceOf(SocialManager::class, $manager);
        self::assertSame('github', $manager->defaultDriver());

        $driver = $manager->driver();
        self::assertInstanceOf(GithubProvider::class, $driver);
        self::assertSame($driver, $manager->driver('github'));

        self::assertInstanceOf(GoogleProvider::class, $manager->driver('google'));

        $custom = new class implements Provider {
            public function name(): string
            {
                return 'custom';
            }

            public function configured(): bool
            {
                return true;
            }

            public function redirectUrl(string $state = ''): string
            {
                return 'https://custom.test/authorize';
            }

            public function userFromCode(string $code): SocialUser
            {
                return new SocialUser('1', 'custom', 'Custom', 'custom@example.test');
            }

            public function userFromToken(string $token): SocialUser
            {
                return $this->userFromCode('');
            }
        };

        $manager->extend('custom', static fn (): Provider => $custom);
        self::assertSame($custom, $manager->driver('custom'));

        $manager->forget('custom');
        self::assertSame($custom, $manager->driver('custom'));

        $this->expectException(InvalidArgumentException::class);
        $manager->driver('myspace');
    }

    public function testTheFacadeResolvesTheManager(): void
    {
        new Application($this->basePath);

        $driver = Social::driver('github');

        self::assertInstanceOf(GithubProvider::class, $driver);
    }

    private function github(SocialFakeTransport $transport): GithubProvider
    {
        return new GithubProvider(new Client($transport), [
            'client_id' => 'github-id',
            'client_secret' => 'github-secret',
            'redirect' => 'https://app.test/auth/github/callback',
        ]);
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

final class SocialFakeTransport implements Transport
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string, options: array<string, mixed>}> */
    public array $requests = [];

    /** @var list<array{status: int, headers: array<string, list<string>>, body: string}> */
    private array $responses = [];

    public function pushJson(int $status, array $payload): void
    {
        $this->responses[] = [
            'status' => $status,
            'headers' => ['content-type' => ['application/json']],
            'body' => json_encode($payload, JSON_THROW_ON_ERROR),
        ];
    }

    public function send(string $method, string $url, array $headers, string $body, array $options = []): array
    {
        $this->requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
            'options' => $options,
        ];

        $response = array_shift($this->responses);

        return $response ?? ['status' => 200, 'headers' => [], 'body' => '{}'];
    }
}
