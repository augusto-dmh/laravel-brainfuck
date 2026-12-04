<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use InvalidArgumentException;
use Laravel\Brainfuck\Http\Kernel;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Route;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Program;
use PHPUnit\Framework\TestCase;
use Throwable;

final class HttpTest extends TestCase
{
    public function testRequestCreateAndAccessors(): void
    {
        $request = Request::create('post', '/hello/world?name=Alice&age=30', [
            'X-Test' => 'value',
            'Accept' => 'text/plain',
        ], 'body-content');

        $this->assertSame('POST', $request->method());
        $this->assertSame('/hello/world', $request->path());
        $this->assertSame('Alice', $request->query('name'));
        $this->assertSame('30', $request->query('age'));
        $this->assertNull($request->query('missing'));
        $this->assertSame('fallback', $request->query('missing', 'fallback'));
        $this->assertSame('value', $request->header('X-Test'));
        $this->assertSame('body-content', $request->body());
        $this->assertTrue($request->isMethod('post'));
        $this->assertTrue($request->isMethod('POST'));
        $this->assertFalse($request->isMethod('GET'));
        $this->assertSame('text/plain', $request->headers()['Accept']);
    }

    public function testRequestCaseInsensitiveHeaderAndQueryAccess(): void
    {
        $request = Request::create('GET', '/search?Term=brainfuck', ['Content-Type' => 'text/plain']);

        $this->assertSame('brainfuck', $request->query('term'));
        $this->assertSame('brainfuck', $request->query('TERM'));
        $this->assertSame('text/plain', $request->header('content-type'));
        $this->assertSame('text/plain', $request->header('CONTENT-TYPE'));
    }

    public function testRequestAttributesDefaultAndPersist(): void
    {
        $request = Request::create('GET', '/');

        $this->assertFalse($request->hasAttribute('router.matched'));
        $this->assertNull($request->attribute('router.matched'));
        $this->assertSame('fallback', $request->attribute('router.matched', 'fallback'));

        $request->setAttribute('router.matched', false);

        $this->assertTrue($request->hasAttribute('router.matched'));
        $this->assertFalse($request->attribute('router.matched', true));
    }

    public function testRequestFromGlobals(): void
    {
        $oldServer = $_SERVER;
        $oldGet = $_GET;

        try {
            $_SERVER['REQUEST_METHOD'] = 'PUT';
            $_SERVER['REQUEST_URI'] = '/from-globals?foo=bar';
            $_SERVER['HTTP_X_CUSTOM'] = 'hello';
            $_SERVER['CONTENT_TYPE'] = 'application/json';
            $_GET = ['foo' => 'bar'];

            $request = Request::fromGlobals();

            $this->assertSame('PUT', $request->method());
            $this->assertSame('/from-globals', $request->path());
            $this->assertSame('bar', $request->query('FOO'));
            $this->assertSame('hello', $request->header('x-custom'));
            $this->assertSame('application/json', $request->header('content-type'));
        } finally {
            $_SERVER = $oldServer;
            $_GET = $oldGet;
        }
    }

    public function testResponseFactoriesAndImmutability(): void
    {
        $text = Response::text('ok', 201, ['X-A' => '1']);
        $this->assertSame('ok', $text->body());
        $this->assertSame(201, $text->status());
        $this->assertSame('1', $text->header('x-a'));

        $html = Response::html('<h1>hi</h1>');
        $this->assertSame('<h1>hi</h1>', $html->body());
        $this->assertSame(200, $html->status());

        $json = Response::json(['a' => 1, 'b' => '/']);
        $this->assertSame('{"a":1,"b":"/"}', $json->body());
        $this->assertSame('application/json', $json->header('Content-Type'));

        $redirect = Response::redirect('/there', 303);
        $this->assertSame(303, $redirect->status());
        $this->assertSame('/there', $redirect->header('Location'));

        $notFound = Response::notFound();
        $this->assertSame(404, $notFound->status());
        $this->assertSame('Not Found', $notFound->body());

        $noContent = Response::noContent();
        $this->assertSame(204, $noContent->status());
        $this->assertSame('', $noContent->body());

        $changed = $text->withStatus(202)->withHeader('X-B', '2');
        $this->assertSame(201, $text->status());
        $this->assertNull($text->header('X-B'));
        $this->assertSame(202, $changed->status());
        $this->assertSame('2', $changed->header('x-b'));
    }

    public function testResponseValidationRejectsInvalidStatusAndHeaders(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Response('bad', 99);
    }

    public function testResponseRejectsCrlfHeaderName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Response::text('x')->withHeader("Bad\r\nName", 'value');
    }

    public function testResponseRejectsCrlfHeaderValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Response::text('x')->withHeader('X-Test', "bad\r\nvalue");
    }

    public function testRoutingParamsAndDecoding(): void
    {
        $router = new Router();
        $router->get('/users/{id}', function (string $id) {
            return ['id' => $id];
        });
        $router->get('/files/{name}', function (string $name) {
            return $name;
        });

        $response = $router->dispatch(Request::create('GET', '/users/42'));
        $this->assertSame(200, $response->status());
        $this->assertSame('{"id":"42"}', $response->body());
        $this->assertSame('application/json', $response->header('Content-Type'));

        $decoded = $router->dispatch(Request::create('GET', '/files/hello%20world'));
        $this->assertSame('hello world', $decoded->body());
    }

    public function testNotFoundMethodNotAllowedAndAllow(): void
    {
        $router = new Router();
        $router->get('/items', fn () => 'items');
        $router->post('/items', fn () => 'created');

        $notFound = $router->dispatch(Request::create('GET', '/missing'));
        $this->assertSame(404, $notFound->status());

        $methodNotAllowed = $router->dispatch(Request::create('PUT', '/items'));
        $this->assertSame(405, $methodNotAllowed->status());
        $allow = $methodNotAllowed->header('Allow');
        $this->assertNotNull($allow);
        $methods = array_map('trim', explode(',', (string) $allow));
        sort($methods);
        $this->assertSame(['GET', 'HEAD', 'POST'], $methods);
    }

    public function testHeadDispatchesToGetAndKernelStripsBody(): void
    {
        $router = new Router();
        $router->get('/head', fn () => Response::text('hello', 200, ['X-Test' => '1']));
        $kernel = new Kernel($router);

        $response = $kernel->handle(Request::create('HEAD', '/head'));

        $this->assertSame(200, $response->status());
        $this->assertSame('', $response->body());
        $this->assertSame('1', $response->header('X-Test'));
        $this->assertSame('5', $response->header('Content-Length'));
    }

    public function testGroupsAndMiddlewareOrder(): void
    {
        $log = [];
        $router = new Router();

        $router->middleware([function (Request $request, \Closure $next) use (&$log) {
            $log[] = 'global-before';
            $response = $next($request);
            $log[] = 'global-after';

            return $response;
        }]);

        $router->group('/api', function (Router $router) use (&$log) {
            $router->group('/v1', function (Router $router) use (&$log) {
                $router->get('/ping', function () use (&$log) {
                    $log[] = 'handler';

                    return Response::text('pong');
                })->middleware([function (Request $request, \Closure $next) use (&$log) {
                    $log[] = 'route-before';
                    $response = $next($request);
                    $log[] = 'route-after';

                    return $response;
                }]);
            }, [function (Request $request, \Closure $next) use (&$log) {
                $log[] = 'group-v1-before';
                $response = $next($request);
                $log[] = 'group-v1-after';

                return $response;
            }]);
        }, [function (Request $request, \Closure $next) use (&$log) {
            $log[] = 'group-api-before';
            $response = $next($request);
            $log[] = 'group-api-after';

            return $response;
        }]);

        $response = $router->dispatch(Request::create('GET', '/api/v1/ping'));

        $this->assertSame('pong', $response->body());
        $this->assertSame([
            'global-before',
            'group-api-before',
            'group-v1-before',
            'route-before',
            'handler',
            'route-after',
            'group-v1-after',
            'group-api-after',
            'global-after',
        ], $log);
    }

    public function testGlobalMiddlewareWrapsNotFound(): void
    {
        $router = new Router();
        $router->middleware([function (Request $request, \Closure $next) {
            $response = $next($request);

            return $response->withHeader('X-Wrapped', '1');
        }]);

        $response = $router->dispatch(Request::create('GET', '/missing'));
        $this->assertSame(404, $response->status());
        $this->assertSame('1', $response->header('X-Wrapped'));
    }

    public function testHandlerInjectionCoercionAndDefaults(): void
    {
        $router = new Router();
        $router->get('/users/{id}/{active}', function (Request $request, int $id, bool $active, string $missing = 'default') {
            return [
                'path' => $request->path(),
                'id' => $id,
                'active' => $active,
                'missing' => $missing,
            ];
        });

        $response = $router->dispatch(Request::create('GET', '/users/7/true'));
        $this->assertSame(200, $response->status());
        $this->assertSame('{"path":"/users/7/true","id":7,"active":true,"missing":"default"}', $response->body());
    }

    public function testProgramAndBfStringHandlers(): void
    {
        $router = new Router();
        $router->post('/echo-program', Program::fromString(',[.,]', 'echo-program'));
        $router->post('/echo-string', ',[.,]');

        $programResponse = $router->dispatch(Request::create('POST', '/echo-program', [], 'hello'));
        $this->assertSame('hello', $programResponse->body());
        $this->assertSame(200, $programResponse->status());

        $stringResponse = $router->dispatch(Request::create('POST', '/echo-string', [], 'world'));
        $this->assertSame('world', $stringResponse->body());
    }

    public function testJsonResponseAndNormalization(): void
    {
        $router = new Router();
        $router->get('/array', fn () => ['ok' => true]);
        $router->get('/null', fn () => null);
        $router->get('/int', fn () => 42);
        $router->get('/bool', fn () => false);

        $array = $router->dispatch(Request::create('GET', '/array'));
        $this->assertSame('application/json', $array->header('Content-Type'));
        $this->assertSame('{"ok":true}', $array->body());

        $null = $router->dispatch(Request::create('GET', '/null'));
        $this->assertSame(204, $null->status());
        $this->assertSame('', $null->body());

        $int = $router->dispatch(Request::create('GET', '/int'));
        $this->assertSame('42', $int->body());

        $bool = $router->dispatch(Request::create('GET', '/bool'));
        $this->assertSame('0', $bool->body());
    }

    public function testKernelExceptionHandlingDebugAndProduction(): void
    {
        $router = new Router();
        $router->get('/boom', function () {
            throw new InvalidArgumentException('bad input');
        });

        $debugKernel = new Kernel($router, true);
        $debug = $debugKernel->handle(Request::create('GET', '/boom'));
        $this->assertSame(500, $debug->status());
        $this->assertSame('InvalidArgumentException: bad input', $debug->body());

        $prodKernel = new Kernel($router, false);
        $prod = $prodKernel->handle(Request::create('GET', '/boom'));
        $this->assertSame(500, $prod->status());
        $this->assertSame('Internal Server Error', $prod->body());
    }

    public function testFallbackHandler(): void
    {
        $router = new Router();
        $router->fallback(fn (Request $request) => Response::text('fallback:'.$request->path(), 404));

        $response = $router->dispatch(Request::create('GET', '/nope'));
        $this->assertSame(404, $response->status());
        $this->assertSame('fallback:/nope', $response->body());
    }

    public function testRouteRejectsMalformedPlaceholdersAndDuplicateNames(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Route('GET', '/users/{id}/{id}', fn () => 'x');
    }

    public function testRouteRejectsMalformedPlaceholderSyntax(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Route('GET', '/users/{id', fn () => 'x');
    }
}
