<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Console\Application;
use Laravel\Brainfuck\Http\Kernel;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Router;
use PHPUnit\Framework\TestCase;

final class DemoAppTest extends TestCase
{
    public function testTheLandingPageIsRendered(): void
    {
        $response = $this->dispatch('GET', '/');

        self::assertSame(200, $response->status());
        self::assertSame('text/html; charset=UTF-8', $response->header('Content-Type'));
        self::assertStringContainsString("Laravel, let's", $response->body());
        self::assertStringContainsString('This page is Brainfuck', $response->body());
        self::assertStringContainsString('v'.Application::VERSION, $response->body());
        self::assertStringContainsString(date('Y'), $response->body());
        self::assertStringContainsString('Batteries included. Sanity optional.', $response->body());
    }

    public function testHelloRouteInjectsAndEscapesTheName(): void
    {
        $response = $this->dispatch('GET', '/hello/Augusto%20Henriques');

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Hello, Augusto Henriques!', $response->body());
        self::assertStringContainsString('17 bytes of input', $response->body());
    }

    public function testHelloRouteEscapesHtml(): void
    {
        $response = $this->dispatch('GET', '/hello/%3Cscript%3Ealert(1)%3C%2Fscript%3E');

        self::assertSame(200, $response->status());
        self::assertStringNotContainsString('<script>alert(1)</script>', $response->body());
        self::assertStringContainsString('&lt;script&gt;', $response->body());
    }

    public function testEchoRouteRunsRawBrainfuckWithTheRequestBody(): void
    {
        $response = $this->dispatch('POST', '/echo', [], "keep\nthis");

        self::assertSame(200, $response->status());
        self::assertSame("keep\nthis", $response->body());
        self::assertSame('text/plain; charset=UTF-8', $response->header('Content-Type'));
    }

    public function testProgramRouteRunsAFile(): void
    {
        $response = $this->dispatch('GET', '/programs/hello');

        self::assertSame(200, $response->status());
        self::assertSame("Hello World!\n", $response->body());
    }

    public function testHealthEndpointReturnsJson(): void
    {
        $response = $this->dispatch('GET', '/health');

        self::assertSame(200, $response->status());
        self::assertSame('application/json', $response->header('Content-Type'));

        $payload = json_decode($response->body(), true);
        self::assertIsArray($payload);
        self::assertSame('ok', $payload['status'] ?? null);
        self::assertSame(8, $payload['instructions'] ?? null);
    }

    public function testApiGroupReturnsJson(): void
    {
        $response = $this->dispatch('GET', '/api/hello/Augusto');

        self::assertSame(200, $response->status());
        self::assertSame('application/json', $response->header('Content-Type'));

        $payload = json_decode($response->body(), true);
        self::assertIsArray($payload);
        self::assertSame('Hello, Augusto!', $payload['message'] ?? null);
    }

    public function testMiddlewareRejectsAndAccepts(): void
    {
        $rejected = $this->dispatch('GET', '/guarded');
        self::assertSame(401, $rejected->status());

        $accepted = $this->dispatch('GET', '/guarded', ['X-Brainfuck' => 'yes']);
        self::assertSame(200, $accepted->status());
    }

    public function testFallbackReturns404(): void
    {
        $response = $this->dispatch('GET', '/nothing/here');

        self::assertSame(404, $response->status());
        self::assertStringContainsString('pointer left the tape', $response->body());
    }

    public function testHeadMatchesGetAndStripsTheBody(): void
    {
        $response = $this->dispatch('HEAD', '/');

        self::assertSame(200, $response->status());
        self::assertSame('', $response->body());
    }

    public function testWrongMethodReturns405WithAllow(): void
    {
        $response = $this->dispatch('POST', '/');

        self::assertSame(405, $response->status());

        $allow = $response->header('Allow');
        self::assertIsString($allow);
        self::assertStringContainsString('GET', $allow);
    }

    public function testQueryStringsAndTrailingSlashesAreIgnoredForRouting(): void
    {
        self::assertSame(200, $this->dispatch('GET', '/health?verbose=1')->status());
        self::assertSame(200, $this->dispatch('GET', '/health/')->status());
    }

    /** @param array<string, string> $headers */
    private function dispatch(string $method, string $uri, array $headers = [], string $body = ''): Response
    {
        return (new Kernel($this->router(), debug: true))->handle(
            Request::create($method, $uri, $headers, $body),
        );
    }

    private function router(): Router
    {
        $router = require dirname(__DIR__, 2).'/app/routes.php';

        self::assertInstanceOf(Router::class, $router);

        return $router;
    }
}
