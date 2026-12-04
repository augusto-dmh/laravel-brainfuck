<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Http\Client\Client;

/**
 * @method static \Laravel\Brainfuck\Http\Client\Client baseUrl(string $url)
 * @method static \Laravel\Brainfuck\Http\Client\Client withHeaders(array<string, string> $headers)
 * @method static \Laravel\Brainfuck\Http\Client\Client withToken(string $token)
 * @method static \Laravel\Brainfuck\Http\Client\PendingRequest get(string $url = '')
 * @method static \Laravel\Brainfuck\Http\Client\PendingRequest post(string $url = '')
 * @method static \Laravel\Brainfuck\Http\Client\PendingRequest put(string $url = '')
 * @method static \Laravel\Brainfuck\Http\Client\PendingRequest patch(string $url = '')
 * @method static \Laravel\Brainfuck\Http\Client\PendingRequest delete(string $url = '')
 * @method static \Laravel\Brainfuck\Http\Client\PendingRequest head(string $url = '')
 * @method static \Laravel\Brainfuck\Http\Client\PendingRequest request(string $method, string $url = '')
 */
final class Http extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Client::class;
    }
}
