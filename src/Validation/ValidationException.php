<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Validation;

use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use RuntimeException;

/**
 * Thrown when validation fails. The router turns it into a redirect with
 * flashed errors for HTML requests, or a 422 JSON response for APIs.
 */
final class ValidationException extends RuntimeException
{
    /** @var array<string, list<string>> */
    private readonly array $errors;

    /** @var array<string, mixed> */
    private readonly array $input;

    /**
     * @param array<string, list<string>> $errors
     * @param array<string, mixed> $input
     */
    public function __construct(array $errors, array $input = [])
    {
        parent::__construct('The given data was invalid.');

        $this->errors = $errors;
        $this->input = $input;
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @return array<string, mixed>
     */
    public function input(): array
    {
        return $this->input;
    }

    public function render(Request $request): Response
    {
        if ($request->expectsJson() || ! $request->hasSession()) {
            return Response::json([
                'message' => 'The given data was invalid.',
                'errors' => $this->errors,
            ], 422);
        }

        $session = $request->session();
        $session->flashErrors($this->errors);
        $session->flashInput($this->input);

        return Response::redirect($this->backUrl($request), 302);
    }

    private function backUrl(Request $request): string
    {
        $referer = $request->header('Referer');

        if ($referer === null || $referer === '') {
            return '/';
        }

        $parts = parse_url($referer);

        if ($parts === false) {
            return '/';
        }

        $host = $parts['host'] ?? null;

        if ($host === null) {
            $path = $parts['path'] ?? '/';

            return $path === '' ? '/' : $path;
        }

        $requestHost = $request->header('Host', 'localhost');

        if (is_string($requestHost) && strcasecmp($host, $requestHost) === 0) {
            return $referer;
        }

        return '/';
    }
}
