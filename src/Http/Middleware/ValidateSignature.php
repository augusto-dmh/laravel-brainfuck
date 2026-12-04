<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http\Middleware;

use Closure;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\UrlSigner;
use RuntimeException;

/**
 * Rejects requests whose signed URL is missing, tampered with or expired.
 */
final class ValidateSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $application = Application::instance();

        if ($application === null) {
            throw new RuntimeException('Signature middleware requires a bootstrapped application.');
        }

        $signer = $application->make(UrlSigner::class);

        if (! $signer instanceof UrlSigner) {
            throw new RuntimeException('The URL signer could not be resolved.');
        }

        if ($signer->validate($request->fullUrl())) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return Response::json(['message' => 'Invalid signature.'], 403);
        }

        return Response::html(
            '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>403 — Invalid signature</title>'
            .'<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0b0b0f;color:#f5f5f7;'
            .'font:17px/1.7 ui-monospace,Menlo,monospace}main{max-width:620px;padding:48px;border:1px solid #2a2a33;'
            .'border-radius:16px;background:#121218}h1{color:#ff2d20}a{color:#ff2d20}</style></head><body><main>'
            .'<p>403</p><h1>Invalid or expired signature.</h1><p>This link was not signed by the tape.</p>'
            .'<p><a href="/">Back home</a></p></main></body></html>',
            403,
        );
    }
}
