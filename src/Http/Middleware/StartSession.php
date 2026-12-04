<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http\Middleware;

use Closure;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\CookieJar;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Session\Manager;
use Laravel\Brainfuck\Session\Store;
use RuntimeException;

/**
 * Starts a session for the request, saves it after the response and attaches
 * the session cookie together with any cookies queued during the request.
 */
final class StartSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $application = Application::instance();

        if ($application === null) {
            return $next($request);
        }

        $manager = $application->make(Manager::class);
        $jar = $application->make(CookieJar::class);

        if (! $manager instanceof Manager || ! $jar instanceof CookieJar) {
            throw new RuntimeException('The session services are not available.');
        }

        $jar->flush();

        $session = $manager->start($request);
        $request->setSession($session);

        $application->setInstance(Store::class, $session);
        $application->setInstance(Request::class, $request);

        $response = $next($request);

        $manager->save($session);
        $response = $response->withCookie($manager->cookie($session));

        foreach ($jar->queued() as $cookie) {
            $response = $response->withCookie($cookie);
        }

        $jar->flush();

        return $response;
    }
}
