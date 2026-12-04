<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Http\Kernel;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Route;
use Laravel\Brainfuck\Http\Router;
use PHPUnit\Framework\TestCase;

final class HttpEdgeTest extends TestCase
{
    public function testHeadOfNoContentDoesNotSendContentLength(): void
    {
        $router = new Router();
        $router->get('/empty', fn (): Response => Response::noContent());

        $response = (new Kernel($router))->handle(Request::create('HEAD', '/empty'));

        self::assertSame(204, $response->status());
        self::assertSame('', $response->body());
        self::assertNull($response->header('Content-Length'));
    }

    public function testRoutesDoNotMatchATrailingNewline(): void
    {
        $route = new Route('GET', '/health', fn (): string => 'ok');

        self::assertNull($route->matchPath("/health\n"));
        self::assertSame([], $route->matchPath('/health'));
    }
}
