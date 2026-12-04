<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http;

use Closure;
use InvalidArgumentException;
use Laravel\Brainfuck\Program;
use Stringable;

final class Route
{
    private string $method;

    private string $uri;

    /** @var array<int, string> */
    private array $parameterNames = [];

    private string $pattern;

    /** @var array<int, string|object> */
    private array $middleware = [];

    public function __construct(string $method, string $uri, private mixed $handler)
    {
        $this->method = strtoupper($method);
        $this->uri = self::normalizeUri($uri);
        $this->compilePattern($this->uri);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function uri(): string
    {
        return $this->uri;
    }

    public function handler(): mixed
    {
        return $this->handler;
    }

    /**
     * @param  array<int|string, mixed>|string  $middleware
     */
    public function middleware(array|string $middleware): self
    {
        $items = is_array($middleware) ? $middleware : [$middleware];
        foreach ($items as $item) {
            if (! is_string($item) && ! is_object($item)) {
                throw new InvalidArgumentException('Middleware must be a string, object, or array of those.');
            }
            $this->middleware[] = $item;
        }

        return $this;
    }

    /**
     * @return array<int, string|object>
     */
    public function middlewareList(): array
    {
        return $this->middleware;
    }

    public function describeHandler(): string
    {
        $handler = $this->handler;

        if ($handler instanceof Program) {
            return 'program:'.$handler->name();
        }

        if (is_string($handler)) {
            return 'bf:'.substr($handler, 0, 40);
        }

        if ($handler instanceof Closure) {
            return 'closure';
        }

        if (is_array($handler) && count($handler) === 2) {
            [$class, $method] = $handler;
            $className = is_object($class) ? $class::class : (is_string($class) ? $class : 'unknown');
            $methodName = is_string($method) ? $method : 'unknown';

            return $className.'@'.$methodName;
        }

        if (is_object($handler) && method_exists($handler, '__invoke')) {
            return $handler::class.'@__invoke';
        }

        if (is_object($handler)) {
            return $handler::class;
        }

        return get_debug_type($handler);
    }

    /**
     * @return array<string, string>|null
     */
    public function matches(string $method, string $path): ?array
    {
        if ($this->method !== strtoupper($method)) {
            return null;
        }

        return $this->matchPath($path);
    }

    /**
     * @return array<string, string>|null
     */
    public function matchPath(string $path): ?array
    {
        $path = self::normalizeUri($path);

        if (preg_match($this->pattern, $path, $matches) !== 1) {
            return null;
        }

        $params = [];
        foreach ($this->parameterNames as $name) {
            if (array_key_exists($name, $matches)) {
                $params[$name] = rawurldecode($matches[$name]);
            }
        }

        return $params;
    }

    public static function normalizeUri(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            $path = '/';
        }

        if ($path[0] !== '/') {
            $path = '/'.$path;
        }

        $path = preg_replace('#/+#', '/', $path) ?? $path;

        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }

        return $path === '' ? '/' : $path;
    }

    private function compilePattern(string $uri): void
    {
        $segments = explode('/', trim($uri, '/'));
        if ($uri === '/') {
            $segments = [];
        }

        $regexParts = [];
        foreach ($segments as $segment) {
            if ($segment === '') {
                continue;
            }

            if (str_contains($segment, '{') || str_contains($segment, '}')) {
                if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $segment, $m) !== 1) {
                    throw new InvalidArgumentException("Malformed route placeholder in [{$uri}].");
                }
                $name = $m[1];
                if (in_array($name, $this->parameterNames, true)) {
                    throw new InvalidArgumentException("Duplicate route parameter [{$name}] in [{$uri}].");
                }
                $this->parameterNames[] = $name;
                $regexParts[] = '(?P<'.$name.'>[^/]+)';
                continue;
            }

            $regexParts[] = preg_quote($segment, '#');
        }

        $this->pattern = '#^/'.implode('/', $regexParts).'\z#';
    }
}
