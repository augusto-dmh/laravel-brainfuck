<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Http\Kernel;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Router;
use PHPUnit\Framework\TestCase;

final class HeadRouteTest extends TestCase
{
    public function testAnExplicitHeadRouteWinsOverTheGetFallback(): void
    {
        $router = new Router();
        $router->get('/resource', fn () => Response::text('get body', 200, ['X-Route' => 'get']));
        $router->head('/resource', fn () => Response::text('head body', 200, ['X-Route' => 'head']));

        $response = (new Kernel($router))->handle(Request::create('HEAD', '/resource'));

        self::assertSame('head', $response->header('X-Route'));
        self::assertSame('', $response->body());
        self::assertSame('9', $response->header('Content-Length'));
    }

    public function testHeadFallsBackToGetWhenNoHeadRouteExists(): void
    {
        $router = new Router();
        $router->get('/resource', fn () => Response::text('get body'));

        $response = (new Kernel($router))->handle(Request::create('HEAD', '/resource'));

        self::assertSame(200, $response->status());
        self::assertSame('', $response->body());
        self::assertSame('8', $response->header('Content-Length'));
    }
}
