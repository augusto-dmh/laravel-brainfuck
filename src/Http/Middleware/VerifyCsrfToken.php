<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http\Middleware;

use Closure;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;

/**
 * Rejects state-changing requests that do not carry the session CSRF token.
 */
final class VerifyCsrfToken
{
    /** @var list<string> */
    private array $except;

    /**
     * @param list<string> $except
     */
    public function __construct(array $except = ['/echo', '/api/*', '/guarded'])
    {
        $this->except = $except;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isReading() || $this->inExceptArray($request)) {
            return $next($request);
        }

        // Let routing answer 404/405 instead of masking it with 419 when no route
        // would accept this method and path.
        if ($request->attribute('router.matched') === false) {
            return $next($request);
        }

        if (! $request->hasSession()) {
            return $next($request);
        }

        $token = $request->input('_token');

        if (! is_string($token) || $token === '') {
            $token = $request->header('X-CSRF-TOKEN');
        }

        $expected = $request->session()->token();

        if (! is_string($token) || ! hash_equals($expected, $token)) {
            return Response::text('Page Expired', 419);
        }

        return $next($request);
    }

    private function inExceptArray(Request $request): bool
    {
        $path = $request->path();

        foreach ($this->except as $except) {
            $pattern = '#^'.str_replace('\*', '.*', preg_quote($except, '#')).'\z#';

            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }

        return false;
    }
}
