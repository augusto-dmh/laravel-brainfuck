<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http\Client;

/**
 * The transport contract: one request in, one raw response out.
 */
interface Transport
{
    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $options
     * @return array{status: int, headers: array<string, list<string>>, body: string}
     */
    public function send(string $method, string $url, array $headers, string $body, array $options = []): array;
}
