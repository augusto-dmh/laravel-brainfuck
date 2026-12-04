<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http\Middleware;

use Closure;
use Laravel\Brainfuck\Auth\AuthManager;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use RuntimeException;

/**
 * Redirects guests to the login page (or returns 401 for JSON requests).
 */
final class Authenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        $application = Application::instance();

        if ($application === null) {
            throw new RuntimeException('Authentication middleware requires a bootstrapped application.');
        }

        $auth = $application->make(AuthManager::class);

        if (! $auth instanceof AuthManager) {
            throw new RuntimeException('The authentication manager could not be resolved.');
        }

        if ($auth->check()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return Response::json(['message' => 'Unauthenticated.'], 401);
        }

        if ($request->hasSession()) {
            $request->session()->put('url.intended', $request->path());
        }

        return Response::redirect('/login');
    }
}
