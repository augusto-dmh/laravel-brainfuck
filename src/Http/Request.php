<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http;

use Laravel\Brainfuck\Session\Store;
use Laravel\Brainfuck\Support\Arr;
use Laravel\Brainfuck\Validation\Validator;
use RuntimeException;

final class Request
{
    private ?Store $session = null;

    /** @var array<string, mixed> */
    private array $attributes = [];

    /**
     * @param  array<string, string>  $query
     * @param  array<string, string>  $headers
     * @param  array<string, string>  $headerLookup
     * @param  array<string, string>  $queryLookup
     * @param  array<string, string>  $cookies
     * @param  array<string, mixed>  $files
     */
    private function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $headers,
        private readonly array $headerLookup,
        private readonly array $queryLookup,
        private readonly array $cookies,
        private readonly string $body,
        private readonly array $files = [],
        private readonly string $queryString = '',
    ) {
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $files
     */
    public static function create(string $method, string $uri, array $headers = [], string $body = '', array $files = []): self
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
        $cookies = self::parseCookies(self::findHeader($normalizedHeaders, 'cookie') ?? '');

        return new self($method, $path, $query, $normalizedHeaders, $headerLookup, $queryLookup, $cookies, $body, $files, $parts['query'] ?? '');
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

        $cookies = [];
        foreach ($_COOKIE as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $cookies[$key] = $value;
            }
        }

        $body = file_get_contents('php://input');
        if ($body === false) {
            $body = '';
        }

        // PHP consumes a multipart body before userland code runs, so the
        // fields land in $_POST and php://input stays empty. Re-encode them so
        // form fields (including the CSRF token) travel with the upload.
        if ($body === '' && $_POST !== []) {
            $encoded = http_build_query($_POST);

            if ($encoded !== '') {
                $body = $encoded;
            }
        }

        [$normalizedHeaders, $headerLookup] = self::normalizeHeaders($headers);
        $queryLookup = self::normalizeLookup($query);
        $files = self::normalizeUploadedFiles($_FILES);

        $parts = parse_url($uri);
        $path = $parts['path'] ?? '/';
        if ($path === '') {
            $path = '/';
        }
        if ($path[0] !== '/') {
            $path = '/'.$path;
        }

        return new self($method, $path, $query, $normalizedHeaders, $headerLookup, $queryLookup, $cookies, $body, $files, $parts['query'] ?? '');
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function queryString(): string
    {
        return $this->queryString;
    }

    public function fullUrl(): string
    {
        return $this->queryString === '' ? $this->path : $this->path.'?'.$this->queryString;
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

    public function cookie(string $name, ?string $default = null): ?string
    {
        return $this->cookies[$name] ?? $default;
    }

    /**
     * @return array<string, string>
     */
    public function cookies(): array
    {
        return $this->cookies;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * Body parameters (form-encoded or JSON), without query parameters.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $contentType = strtolower($this->header('Content-Type') ?? '');

        if (str_contains($contentType, 'json')) {
            $decoded = json_decode($this->body, true);

            if (! is_array($decoded)) {
                return [];
            }

            $input = [];
            foreach ($decoded as $key => $value) {
                if (is_string($key)) {
                    $input[$key] = $value;
                }
            }

            return array_merge($input, $this->files);
        }

        $parsed = [];
        if ($this->body !== '') {
            parse_str($this->body, $parsed);
        }

        $input = [];
        foreach ($parsed as $key => $value) {
            if (is_string($key)) {
                $input[$key] = $value;
            }
        }

        return array_merge($input, $this->files);
    }

    public function file(string $key): ?UploadedFile
    {
        $file = Arr::get($this->files, $key);

        return $file instanceof UploadedFile ? $file : null;
    }

    public function hasFile(string $key): bool
    {
        return Arr::has($this->files, $key);
    }

    /**
     * @return array<string, mixed>
     */
    public function files(): array
    {
        return $this->files;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $input = $this->all();

        if (Arr::has($input, $key)) {
            return Arr::get($input, $key, $default);
        }

        return Arr::get($this->query, $key, $default);
    }

    public function has(string $key): bool
    {
        return Arr::has($this->all(), $key) || Arr::has($this->query, $key);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public function only(array $keys): array
    {
        $values = [];

        foreach ($keys as $key) {
            if ($this->has($key)) {
                $values[$key] = $this->input($key);
            }
        }

        return $values;
    }

    public function old(string $key, mixed $default = null): mixed
    {
        $session = $this->sessionOrNull();

        if ($session === null) {
            return $default;
        }

        return Arr::get($session->oldInput(), $key, $default);
    }

    /**
     * @param  array<string, string|list<string>>  $rules
     * @param  array<string, string>  $messages
     * @return array<string, mixed>
     */
    public function validate(array $rules, array $messages = []): array
    {
        return Validator::make($this->all(), $rules, $messages)->validate();
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    public function isReading(): bool
    {
        return in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    public function expectsJson(): bool
    {
        $accept = strtolower($this->header('Accept') ?? '');

        return str_contains($accept, 'application/json')
            || str_contains($accept, 'application/*+json')
            || strtolower($this->header('X-Requested-With') ?? '') === 'xmlhttprequest';
    }

    public function ip(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        return is_string($ip) && $ip !== '' ? $ip : '127.0.0.1';
    }

    public function setSession(Store $session): void
    {
        $this->session = $session;
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function attribute(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->attributes) ? $this->attributes[$key] : $default;
    }

    public function hasAttribute(string $key): bool
    {
        return array_key_exists($key, $this->attributes);
    }

    public function hasSession(): bool
    {
        return $this->session !== null;
    }

    public function sessionOrNull(): ?Store
    {
        return $this->session;
    }

    public function session(): Store
    {
        if ($this->session === null) {
            throw new RuntimeException('No session is attached to this request.');
        }

        return $this->session;
    }

    /**
     * @param array<mixed, mixed> $files
     * @return array<string, mixed>
     */
    private static function normalizeUploadedFiles(array $files): array
    {
        $normalized = [];

        foreach ($files as $key => $file) {
            if (! is_string($key) || ! is_array($file)) {
                continue;
            }

            $name = $file['name'] ?? null;

            if (is_array($name)) {
                $normalized[$key] = self::expandUploadedFiles($file, $name);

                continue;
            }

            if (is_string($name)) {
                $normalized[$key] = UploadedFile::fromArray($file);
            }
        }

        return $normalized;
    }

    /**
     * @param array<mixed, mixed> $file
     * @param array<mixed, mixed> $names
     * @return array<int|string, UploadedFile>
     */
    private static function expandUploadedFiles(array $file, array $names): array
    {
        $normalized = [];

        foreach ($names as $index => $name) {
            if (! is_string($name)) {
                continue;
            }

            $normalized[$index] = UploadedFile::fromArray([
                'name' => $name,
                'tmp_name' => is_array($file['tmp_name'] ?? null) ? ($file['tmp_name'][$index] ?? '') : '',
                'size' => is_array($file['size'] ?? null) ? ($file['size'][$index] ?? null) : null,
                'error' => is_array($file['error'] ?? null) ? ($file['error'][$index] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE,
                'type' => is_array($file['type'] ?? null) ? ($file['type'][$index] ?? null) : null,
            ]);
        }

        return $normalized;
    }

    /**
     * @param array<mixed, mixed> $headers
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private static function normalizeHeaders(array $headers): array    {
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

    /**
     * @param array<string, string> $headers
     */
    private static function findHeader(array $headers, string $name): ?string
    {
        foreach ($headers as $header => $value) {
            if (strcasecmp($header, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private static function parseCookies(string $header): array
    {
        if ($header === '') {
            return [];
        }

        $cookies = [];

        foreach (explode(';', $header) as $pair) {
            $position = strpos($pair, '=');

            if ($position === false) {
                continue;
            }

            $name = trim(substr($pair, 0, $position));

            if ($name === '') {
                continue;
            }

            $cookies[$name] = rawurldecode(trim(substr($pair, $position + 1)));
        }

        return $cookies;
    }
}
