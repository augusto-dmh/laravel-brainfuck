<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http;

use Throwable;

final class Kernel
{
    public function __construct(
        private readonly Router $router,
        private readonly bool $debug = false,
    ) {
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->router->dispatch($request);
        } catch (Throwable $e) {
            $response = $this->debug
                ? Response::text($e::class.': '.$e->getMessage(), 500)
                : Response::text('Internal Server Error', 500);
        }

        if ($request->isMethod('HEAD')) {
            $head = new Response('', $response->status(), $response->headers());

            foreach ($response->cookies() as $cookie) {
                $head = $head->withCookie($cookie);
            }

            $status = $response->status();

            // RFC 9110 forbids Content-Length on 1xx, 204 and 304 responses.
            if ($status >= 200 && $status !== 204 && $status !== 304) {
                $head = $head->withHeader('Content-Length', (string) strlen($response->body()));
            }

            return $head;
        }

        return $response;
    }
}
