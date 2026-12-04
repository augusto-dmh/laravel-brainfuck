<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Access;

use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use RuntimeException;

/**
 * Thrown when an ability check fails.
 */
final class AuthorizationException extends RuntimeException
{
    public function __construct(
        private readonly string $ability = '',
        private readonly mixed $subject = null,
    ) {
        parent::__construct('This action is unauthorized.');
    }

    public function ability(): string
    {
        return $this->ability;
    }

    public function subject(): mixed
    {
        return $this->subject;
    }

    public function render(Request $request): Response
    {
        if ($request->expectsJson()) {
            return Response::json(['message' => 'This action is unauthorized.'], 403);
        }

        return Response::html(<<<'HTML'
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>403 — Not allowed</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #0b0b0f; color: #f5f5f7; font: 17px/1.7 ui-monospace, SFMono-Regular, Menlo, monospace; }
        main { max-width: 620px; padding: 48px; border: 1px solid #2a2a33; border-radius: 16px; background: #121218; }
        h1 { color: #ff2d20; font-size: clamp(2rem, 6vw, 3.4rem); line-height: 1.05; margin: 0 0 16px; }
        p { color: #9b9ba3; }
        a { color: #ff2d20; }
    </style>
</head>
<body>
<main>
    <p>403</p>
    <h1>The tape says no.</h1>
    <p>You are authenticated, but this ability was not granted.</p>
    <p><a href="/dashboard">Back to the dashboard</a></p>
</main>
</body>
</html>
HTML, 403);
    }
}
