<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Closure;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Kernel;
use Laravel\Brainfuck\Http\Middleware\StartSession;
use Laravel\Brainfuck\Http\Middleware\VerifyCsrfToken;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class SessionMiddlewareTest extends TestCase
{
    private string $basePath = '';

    private Router $router;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-session-http-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);

        file_put_contents($this->basePath.'/config/app.php', <<<'PHP'
<?php

return [
    'name' => 'Session Test',
    'env' => 'testing',
    'debug' => true,
    'url' => 'http://localhost',
];
PHP);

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

        new Application($this->basePath);

        $this->router = new Router();
        $this->router->middleware([StartSession::class, VerifyCsrfToken::class]);

        $this->router->get('/token', static function (Request $request): Response {
            return Response::text($request->session()->token());
        });

        $this->router->post('/submit', static function (Request $request): Response {
            return Response::text('welcome '.$request->input('name'));
        });

        $this->router->get('/flash', static function (Request $request): Response {
            $request->session()->flash('status', 'Saved.');

            return Response::redirect('/read');
        });

        $this->router->get('/read', static function (Request $request): Response {
            $status = $request->session()->get('status');

            return Response::text(is_string($status) ? $status : 'nothing');
        });

        $this->router->get('/regenerate', static function (Request $request): Response {
            $request->session()->put('user', 'augusto');
            $request->session()->regenerate();

            return Response::text('regenerated');
        });
    }

    protected function tearDown(): void
    {
        Facade::flush();
        Application::flush();

        if ($this->basePath !== '') {
            $this->deleteDirectory($this->basePath);
        }
    }

    public function testSessionCookieIsIssuedAndTheTokenRoundTrips(): void
    {
        $tokenResponse = $this->dispatch('GET', '/token');
        $cookie = $tokenResponse->cookie('brainfuck_session');

        self::assertSame(200, $tokenResponse->status());
        self::assertNotNull($cookie);
        self::assertMatchesRegularExpression('/^[a-f0-9]{40}$/', $cookie->value());
        self::assertSame(64, strlen($tokenResponse->body()));

        $submitted = $this->dispatch(
            'POST',
            '/submit',
            ['Cookie' => 'brainfuck_session='.$cookie->value()],
            '_token='.$tokenResponse->body().'&name=Augusto',
        );

        self::assertSame(200, $submitted->status());
        self::assertSame('welcome Augusto', $submitted->body());
    }

    public function testMissingTokenIsRejected(): void
    {
        $tokenResponse = $this->dispatch('GET', '/token');
        $cookie = $tokenResponse->cookie('brainfuck_session');
        self::assertNotNull($cookie);

        $rejected = $this->dispatch(
            'POST',
            '/submit',
            ['Cookie' => 'brainfuck_session='.$cookie->value()],
            'name=Augusto',
        );

        self::assertSame(419, $rejected->status());
    }

    public function testCsrfDoesNotMaskMethodNotAllowed(): void
    {
        $response = $this->dispatch('POST', '/token', [], 'name=Augusto');

        self::assertSame(405, $response->status());
        self::assertStringContainsString('GET', (string) $response->header('Allow'));
    }

    public function testCsrfDoesNotMaskNotFound(): void
    {
        $response = $this->dispatch('POST', '/missing', [], 'name=Augusto');

        self::assertSame(404, $response->status());
    }

    public function testWrongTokenIsRejected(): void
    {
        $tokenResponse = $this->dispatch('GET', '/token');
        $cookie = $tokenResponse->cookie('brainfuck_session');
        self::assertNotNull($cookie);

        $rejected = $this->dispatch(
            'POST',
            '/submit',
            ['Cookie' => 'brainfuck_session='.$cookie->value()],
            '_token='.str_repeat('a', 64).'&name=Augusto',
        );

        self::assertSame(419, $rejected->status());
    }

    public function testTokenHeaderIsAccepted(): void
    {
        $tokenResponse = $this->dispatch('GET', '/token');
        $cookie = $tokenResponse->cookie('brainfuck_session');
        self::assertNotNull($cookie);

        $accepted = $this->dispatch(
            'POST',
            '/submit',
            [
                'Cookie' => 'brainfuck_session='.$cookie->value(),
                'X-CSRF-TOKEN' => $tokenResponse->body(),
            ],
            'name=Augusto',
        );

        self::assertSame(200, $accepted->status());
    }

    public function testFlashDataSurvivesOneRedirectAndThenDisappears(): void
    {
        $flash = $this->dispatch('GET', '/flash');
        $cookie = $flash->cookie('brainfuck_session');
        self::assertNotNull($cookie);

        $read = $this->dispatch('GET', '/read', ['Cookie' => 'brainfuck_session='.$cookie->value()]);
        self::assertSame('Saved.', $read->body());

        $cookies = $read->cookies();
        self::assertArrayHasKey('brainfuck_session', $cookies);

        $again = $this->dispatch('GET', '/read', ['Cookie' => 'brainfuck_session='.$cookie->value()]);
        self::assertSame('nothing', $again->body());
    }

    public function testRegeneratingTheSessionSendsANewCookie(): void
    {
        $first = $this->dispatch('GET', '/token');
        $firstCookie = $first->cookie('brainfuck_session');
        self::assertNotNull($firstCookie);

        $regenerated = $this->dispatch('GET', '/regenerate', ['Cookie' => 'brainfuck_session='.$firstCookie->value()]);
        $secondCookie = $regenerated->cookie('brainfuck_session');

        self::assertNotNull($secondCookie);
        self::assertNotSame($firstCookie->value(), $secondCookie->value());
    }

    public function testHeadResponsesKeepCookiesButDropTheBody(): void
    {
        $response = $this->dispatch('HEAD', '/token');

        self::assertSame(200, $response->status());
        self::assertSame('', $response->body());
        self::assertNotNull($response->cookie('brainfuck_session'));
    }

    public function testDemoEchoRouteIsCsrfExempt(): void
    {
        $router = require dirname(__DIR__, 2).'/app/routes.php';
        self::assertInstanceOf(Router::class, $router);

        $response = (new Kernel($router, debug: true))->handle(
            Request::create('POST', '/echo', ['Content-Type' => 'text/plain'], 'keep me'),
        );

        self::assertSame(200, $response->status());
        self::assertSame('keep me', $response->body());
    }

    /** @param array<string, string> $headers */
    private function dispatch(string $method, string $uri, array $headers = [], string $body = ''): Response
    {
        if ($body !== '') {
            $headers['Content-Type'] = $headers['Content-Type'] ?? 'application/x-www-form-urlencoded';
        }

        return (new Kernel($this->router, debug: true))->handle(
            Request::create($method, $uri, $headers, $body),
        );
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
