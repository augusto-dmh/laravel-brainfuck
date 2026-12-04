<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouteCoercionTest extends TestCase
{
    public function testIntegerParametersAcceptLeadingZerosAndSigns(): void
    {
        $router = new Router();
        $router->get('/n/{id}', fn (int $id): int => $id);

        self::assertSame('7', $router->dispatch(Request::create('GET', '/n/007'))->body());
        self::assertSame('-7', $router->dispatch(Request::create('GET', '/n/-7'))->body());
        self::assertSame('7', $router->dispatch(Request::create('GET', '/n/+7'))->body());
    }

    public function testFloatAndBooleanParametersAreCoerced(): void
    {
        $router = new Router();
        $router->get('/typed/{ratio}/{flag}', fn (float $ratio, bool $flag): string => $ratio > 1.5 && $flag ? 'yes' : 'no');

        self::assertSame('yes', $router->dispatch(Request::create('GET', '/typed/2.5/true'))->body());
        self::assertSame('no', $router->dispatch(Request::create('GET', '/typed/0.5/on'))->body());
    }
}
