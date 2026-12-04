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
 * Sends already-authenticated users away from login and registration.
 */
final class RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $application = Application::instance();

        if ($application === null) {
            throw new RuntimeException('Guest middleware requires a bootstrapped application.');
        }

        $auth = $application->make(AuthManager::class);

        if (! $auth instanceof AuthManager) {
            throw new RuntimeException('The authentication manager could not be resolved.');
        }

        if ($auth->check()) {
            return Response::redirect('/dashboard');
        }

        return $next($request);
    }
}
