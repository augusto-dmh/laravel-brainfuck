<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http;

final class Request
{
    /**
     * @param  array<string, string>  $query
     * @param  array<string, string>  $headers
     * @param  array<string, string>  $headerLookup
     * @param  array<string, string>  $queryLookup
     */
    private function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $headers,
        private readonly array $headerLookup,
        private readonly array $queryLookup,
        private readonly string $body,
    ) {
    }

    /**
     * @param array<string, string> $headers
     */
    public static function create(string $method, string $uri, array $headers = [], string $body = ''): self
    {
        $method = strtoupper($method);
        $parts = parse_url($uri);
        $path = $parts['path'] ?? '/';
        if ($path === '') {
            $path = '/';
        }
        if ($path[0] !== '/') {
            $path = '/'.$path;
        }

        $rawQuery = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $rawQuery);
        }
        $query = [];
        foreach ($rawQuery as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $query[$key] = $value;
            }
        }

        [$normalizedHeaders, $headerLookup] = self::normalizeHeaders($headers);
        $queryLookup = self::normalizeLookup($query);

        return new self($method, $path, $query, $normalizedHeaders, $headerLookup, $queryLookup, $body);
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');

        if (function_exists('getallheaders')) {
            /** @var array<string, string> $headers */
            $headers = getallheaders();
        } else {
            $headers = [];
            foreach ($_SERVER as $key => $value) {
                if (! is_string($key) || ! is_string($value)) {
                    continue;
                }
                if (str_starts_with($key, 'HTTP_')) {
                    $name = str_replace('_', '-', strtolower(substr($key, 5)));
                    $headers[$name] = $value;
                    continue;
                }
                if ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
                    $name = str_replace('_', '-', strtolower($key));
                    $headers[$name] = $value;
                }
            }
        }

        $query = [];
        foreach ($_GET as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $query[$key] = $value;
            }
        }

        $body = file_get_contents('php://input');
        if ($body === false) {
            $body = '';
        }

        [$normalizedHeaders, $headerLookup] = self::normalizeHeaders($headers);
        $queryLookup = self::normalizeLookup($query);

        $parts = parse_url($uri);
        $path = $parts['path'] ?? '/';
        if ($path === '') {
            $path = '/';
        }
        if ($path[0] !== '/') {
            $path = '/'.$path;
        }

        return new self($method, $path, $query, $normalizedHeaders, $headerLookup, $queryLookup, $body);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function query(string $key, ?string $default = null): ?string
    {
        $lookup = strtolower($key);
        if (array_key_exists($lookup, $this->queryLookup)) {
            $original = $this->queryLookup[$lookup];

            return $this->query[$original] ?? $default;
        }

        return $default;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $lookup = strtolower($name);
        if (array_key_exists($lookup, $this->headerLookup)) {
            $original = $this->headerLookup[$lookup];

            return $this->headers[$original] ?? $default;
        }

        return $default;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    /**
     * @param array<mixed, mixed> $headers
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private static function normalizeHeaders(array $headers): array
    {
        $normalized = [];
        $lookup = [];
        foreach ($headers as $name => $value) {
            if (! is_string($name)) {
                continue;
            }
            $stringValue = is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
            $normalized[$name] = $stringValue;
            $lookup[strtolower($name)] = $name;
        }

        return [$normalized, $lookup];
    }

    /**
     * @param array<mixed, mixed> $values
     * @return array<string, string>
     */
    private static function normalizeLookup(array $values): array
    {
        $lookup = [];
        foreach ($values as $key => $_) {
            if (is_string($key)) {
                $lookup[strtolower($key)] = $key;
            }
        }

        return $lookup;
    }
}
