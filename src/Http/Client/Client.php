<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http\Client;

/**
 * The HTTP client factory: base URL, default headers and per-request objects.
 */
final class Client
{
    /** @var array<string, string> */
    private array $headers = [];

    private string $baseUrl = '';

    public function __construct(
        private readonly Transport $transport = new StreamTransport(),
    ) {
    }

    public function baseUrl(string $url): self
    {
        $this->baseUrl = rtrim($url, '/');

        return $this;
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function withHeaders(array $headers): self
    {
        foreach ($headers as $name => $value) {
            $this->headers[$name] = $value;
        }

        return $this;
    }

    public function withToken(string $token): self
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token]);
    }

    public function get(string $url = ''): PendingRequest
    {
        return $this->request('GET', $url);
    }

    public function post(string $url = ''): PendingRequest
    {
        return $this->request('POST', $url);
    }

    public function put(string $url = ''): PendingRequest
    {
        return $this->request('PUT', $url);
    }

    public function patch(string $url = ''): PendingRequest
    {
        return $this->request('PATCH', $url);
    }

    public function delete(string $url = ''): PendingRequest
    {
        return $this->request('DELETE', $url);
    }

    public function head(string $url = ''): PendingRequest
    {
        return $this->request('HEAD', $url);
    }

    public function request(string $method, string $url = ''): PendingRequest
    {
        $pending = new PendingRequest($this->transport, strtoupper($method), $this->resolve($url));

        if ($this->headers !== []) {
            $pending->withHeaders($this->headers);
        }

        return $pending;
    }

    private function resolve(string $url): string
    {
        if ($url === '') {
            return $this->baseUrl;
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) === 1) {
            return $url;
        }

        return $this->baseUrl === '' ? $url : $this->baseUrl.'/'.ltrim($url, '/');
    }
}
