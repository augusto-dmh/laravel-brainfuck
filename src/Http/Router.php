<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http;

use Closure;
use InvalidArgumentException;
use Laravel\Brainfuck\Bf;
use Laravel\Brainfuck\Program;
use Laravel\Brainfuck\Auth\Access\AuthorizationException;
use Laravel\Brainfuck\Validation\ValidationException;
use ReflectionFunction;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;
use Stringable;
use Throwable;

final class Router
{
    /** @var array<int, Route> */
    private array $routes = [];

    /** @var array<int, string|object> */
    private array $globalMiddleware = [];

    private mixed $fallbackHandler = null;

    /** @var array<int, string> */
    private array $groupPrefixes = [];

    /** @var array<int, array<int, string|object>> */
    private array $groupMiddleware = [];

    public function get(string $uri, mixed $handler): Route
    {
        return $this->addRoute('GET', $uri, $handler);
    }

    public function post(string $uri, mixed $handler): Route
    {
        return $this->addRoute('POST', $uri, $handler);
    }

    public function put(string $uri, mixed $handler): Route
    {
        return $this->addRoute('PUT', $uri, $handler);
    }

    public function patch(string $uri, mixed $handler): Route
    {
        return $this->addRoute('PATCH', $uri, $handler);
    }

    public function delete(string $uri, mixed $handler): Route
    {
        return $this->addRoute('DELETE', $uri, $handler);
    }

    public function head(string $uri, mixed $handler): Route
    {
        return $this->addRoute('HEAD', $uri, $handler);
    }

    public function options(string $uri, mixed $handler): Route
    {
        return $this->addRoute('OPTIONS', $uri, $handler);
    }

    public function any(string $uri, mixed $handler): Route
    {
        return $this->addRoute('*', $uri, $handler);
    }

    /**
     * @param array<int, string|object> $middleware
     */
    public function group(string $prefix, callable $routes, array $middleware = []): void
    {
        $this->groupPrefixes[] = $prefix;
        $this->groupMiddleware[] = $this->normalizeMiddleware($middleware);

        try {
            $routes($this);
        } finally {
            array_pop($this->groupPrefixes);
            array_pop($this->groupMiddleware);
        }
    }

    /**
     * @param  array<int|string, mixed>|string  $middleware
     */
    public function middleware(array|string $middleware): self
    {
        foreach ($this->normalizeMiddleware($middleware) as $item) {
            $this->globalMiddleware[] = $item;
        }

        return $this;
    }

    public function fallback(mixed $handler): void
    {
        $this->fallbackHandler = $handler;
    }

    public function dispatch(Request $request): Response
    {
        $requestMethod = strtoupper($request->method());
        $path = Route::normalizeUri($request->path());

        $request->setAttribute('router.matched', $this->matchesRoute($requestMethod, $path));

        $core = function (Request $request) use ($requestMethod, $path): Response {
            try {
                $candidates = [];
                $allowedMethods = [];

            foreach ($this->routes as $route) {
                $params = $route->matchPath($path);

                if ($params === null) {
                    continue;
                }

                $candidates[] = [$route, $params];
                $routeMethod = $route->method();
                $allowed = $routeMethod === '*'
                    ? ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']
                    : [$routeMethod];

                foreach ($allowed as $method) {
                    $allowedMethods[$method] = true;
                }
            }

            $matchedRoute = null;
            $matchedParams = [];

            // An explicit method (or an any-route) wins over the HEAD-to-GET fallback.
            foreach ($candidates as [$route, $params]) {
                if ($route->method() === $requestMethod || $route->method() === '*') {
                    $matchedRoute = $route;
                    $matchedParams = $params;

                    break;
                }
            }

            if ($matchedRoute === null && $requestMethod === 'HEAD') {
                foreach ($candidates as [$route, $params]) {
                    if ($route->method() === 'GET') {
                        $matchedRoute = $route;
                        $matchedParams = $params;

                        break;
                    }
                }
            }

            if ($matchedRoute !== null) {
                $routeMiddleware = $matchedRoute->middlewareList();
                $handler = function (Request $request) use ($matchedRoute, $matchedParams): Response {
                    return $this->runHandler($matchedRoute->handler(), $request, $matchedParams);
                };

                return $this->runPipeline($routeMiddleware, $request, $handler);
            }

            if ($allowedMethods !== []) {
                $allowed = array_keys($allowedMethods);
                if (in_array('GET', $allowed, true) && ! in_array('HEAD', $allowed, true)) {
                    $allowed[] = 'HEAD';
                }
                sort($allowed);

                return Response::text('Method Not Allowed', 405, ['Allow' => implode(', ', $allowed)]);
            }

            if ($this->fallbackHandler !== null) {
                return $this->runHandler($this->fallbackHandler, $request, []);
            }

                return Response::notFound();
            } catch (ValidationException $exception) {
                // Render inside the middleware pipeline so StartSession saves
                // the flashed errors before the redirect leaves the kernel.
                return $exception->render($request);
            } catch (AuthorizationException $exception) {
                return $exception->render($request);
            }
        };

        return $this->runPipeline($this->globalMiddleware, $request, $core);
    }

    /**
     * @return array<int, Route>
     */
    public function routes(): array
    {
        return $this->routes;
    }

    private function matchesRoute(string $method, string $path): bool
    {
        foreach ($this->routes as $route) {
            if ($route->matchPath($path) === null) {
                continue;
            }

            $routeMethod = $route->method();

            if ($routeMethod === '*' || $routeMethod === $method) {
                return true;
            }

            if ($method === 'HEAD' && $routeMethod === 'GET') {
                return true;
            }
        }

        return false;
    }

    private function addRoute(string $method, string $uri, mixed $handler): Route
    {
        $prefix = $this->currentPrefix();
        $fullUri = $this->joinUri($prefix, $uri);
        $route = new Route($method, $fullUri, $handler);

        foreach ($this->currentGroupMiddleware() as $middleware) {
            $route->middleware([$middleware]);
        }

        $this->routes[] = $route;

        return $route;
    }

    private function currentPrefix(): string
    {
        $prefix = '';
        foreach ($this->groupPrefixes as $part) {
            $prefix = $this->joinUri($prefix, $part);
        }

        return $prefix;
    }

    /**
     * @return array<int, string|object>
     */
    private function currentGroupMiddleware(): array
    {
        $middleware = [];
        foreach ($this->groupMiddleware as $group) {
            foreach ($group as $item) {
                $middleware[] = $item;
            }
        }

        return $middleware;
    }

    private function joinUri(string $prefix, string $uri): string
    {
        $prefix = trim($prefix);
        $uri = trim($uri);

        if ($prefix === '' || $prefix === '/') {
            $prefix = '';
        } else {
            $prefix = '/'.trim($prefix, '/');
        }

        if ($uri === '' || $uri === '/') {
            $uri = '/';
        } else {
            $uri = '/'.trim($uri, '/');
        }

        $joined = $prefix.$uri;
        $joined = preg_replace('#/+#', '/', $joined) ?? $joined;

        return Route::normalizeUri($joined);
    }

    /**
     * @param array<int, string|object> $middleware
     * @param Closure(Request): Response $destination
     */
    private function runPipeline(array $middleware, Request $request, Closure $destination): Response
    {
        $pipeline = array_reduce(
            array_reverse($middleware),
            function (Closure $next, string|object $middleware): Closure {
                return function (Request $request) use ($next, $middleware): Response {
                    $result = $this->invokeMiddleware($middleware, $request, $next);

                    return $this->normalizeToResponse($result, $request);
                };
            },
            $destination,
        );

        $result = $pipeline($request);

        return $this->normalizeToResponse($result, $request);
    }

    /**
     * @param Closure(Request): Response $next
     */
    private function invokeMiddleware(string|object $middleware, Request $request, Closure $next): mixed
    {
        if (is_string($middleware)) {
            if (! class_exists($middleware)) {
                throw new InvalidArgumentException("Middleware class [{$middleware}] does not exist.");
            }
            $middleware = new $middleware();
        }

        if ($middleware instanceof Closure) {
            return $middleware($request, $next);
        }

        if (method_exists($middleware, 'handle')) {
            return $middleware->handle($request, $next);
        }

        throw new InvalidArgumentException('Middleware must be a closure or an object with a handle method.');
    }

    /**
     * @param array<string, string> $params
     */
    private function runHandler(mixed $handler, Request $request, array $params): Response
    {
        if ($handler instanceof Program) {
            return Response::text(Bf::run($handler, $request->body()));
        }

        if (is_string($handler) && ! $this->isCallableHandler($handler)) {
            return Response::text(Bf::run($handler, $request->body()));
        }

        if ($this->isCallableHandler($handler)) {
            $result = $this->invokeCallableHandler($handler, $request, $params);

            return $this->normalizeToResponse($result, $request);
        }

        throw new InvalidArgumentException('Unsupported route handler.');
    }

    private function isCallableHandler(mixed $handler): bool
    {
        if ($handler instanceof Closure) {
            return true;
        }

        if (is_array($handler) && count($handler) === 2) {
            return is_callable($handler);
        }

        if (is_object($handler) && ! $handler instanceof Program && method_exists($handler, '__invoke')) {
            return true;
        }

        // String handlers are BF sources per spec, not callable function names.
        return false;
    }

    /**
     * @param array<string, string> $params
     */
    private function invokeCallableHandler(mixed $handler, Request $request, array $params): mixed
    {
        $reflection = $this->reflectCallable($handler);
        $arguments = [];

        foreach ($reflection->getParameters() as $parameter) {
            $arguments[] = $this->resolveParameter($parameter, $request, $params);
        }

        return $handler(...$arguments);
    }

    private function reflectCallable(mixed $handler): ReflectionFunction|ReflectionMethod
    {
        if ($handler instanceof Closure) {
            return new ReflectionFunction($handler);
        }

        if (is_array($handler) && count($handler) === 2) {
            [$class, $method] = $handler;
            if (is_object($class)) {
                return new ReflectionMethod($class, (string) $method);
            }

            return new ReflectionMethod((string) $class, (string) $method);
        }

        if (is_object($handler) && method_exists($handler, '__invoke')) {
            return new ReflectionMethod($handler, '__invoke');
        }

        throw new InvalidArgumentException('Invalid callable handler.');
    }

    /**
     * @param array<string, string> $params
     */
    private function resolveParameter(ReflectionParameter $parameter, Request $request, array $params): mixed
    {
        $type = $parameter->getType();
        $name = $parameter->getName();

        if ($this->typeAllowsRequest($type) || $name === 'request') {
            return $request;
        }

        $lookup = $this->findRouteParam($name, $params);
        if ($lookup !== null) {
            return $this->coerceParam($lookup, $type, $name);
        }

        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        throw new InvalidArgumentException("Unable to resolve handler parameter [{$name}].");
    }

    /**
     * @param array<string, string> $params
     */
    private function findRouteParam(string $name, array $params): ?string
    {
        if (array_key_exists($name, $params)) {
            return $params[$name];
        }

        $lower = strtolower($name);
        foreach ($params as $key => $value) {
            if (strtolower($key) === $lower) {
                return $value;
            }
        }

        return null;
    }

    private function typeAllowsRequest(?ReflectionType $type): bool
    {
        if ($type instanceof ReflectionNamedType) {
            return ! $type->isBuiltin() && is_a(Request::class, $type->getName(), true);
        }

        if ($type instanceof ReflectionUnionType) {
            foreach ($type->getTypes() as $inner) {
                if ($inner instanceof ReflectionNamedType && ! $inner->isBuiltin() && is_a(Request::class, $inner->getName(), true)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function coerceParam(string $value, ?ReflectionType $type, string $name): mixed
    {
        $target = $this->scalarTargetType($type);
        if ($target === null) {
            return $value;
        }

        return match ($target) {
            'string' => $value,
            'int' => $this->coerceInt($value, $name),
            'float' => $this->coerceFloat($value, $name),
            'bool' => $this->coerceBool($value, $name),
            default => $value,
        };
    }

    private function scalarTargetType(?ReflectionType $type): ?string
    {
        if ($type instanceof ReflectionNamedType && $type->isBuiltin()) {
            return in_array($type->getName(), ['int', 'float', 'bool', 'string'], true) ? $type->getName() : null;
        }

        if ($type instanceof ReflectionUnionType) {
            foreach ($type->getTypes() as $inner) {
                if ($inner instanceof ReflectionNamedType && $inner->isBuiltin() && in_array($inner->getName(), ['int', 'float', 'bool', 'string'], true)) {
                    return $inner->getName();
                }
            }
        }

        return null;
    }

    private function coerceInt(string $value, string $name): int
    {
        if (preg_match('/^[+-]?\d+$/', $value) !== 1) {
            throw new InvalidArgumentException("Unable to coerce route parameter [{$name}] to int.");
        }

        return (int) $value;
    }

    private function coerceFloat(string $value, string $name): float
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException("Unable to coerce route parameter [{$name}] to float.");
        }

        return (float) $value;
    }

    private function coerceBool(string $value, string $name): bool
    {
        $normalized = strtolower($value);
        return match ($normalized) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => throw new InvalidArgumentException("Unable to coerce route parameter [{$name}] to bool."),
        };
    }

    private function normalizeToResponse(mixed $result, Request $request): Response
    {
        if ($result instanceof Response) {
            return $result;
        }

        if ($result instanceof Program) {
            return Response::text(Bf::run($result, $request->body()));
        }

        if (is_string($result)) {
            return Response::text($result);
        }

        if (is_array($result)) {
            return Response::json($result);
        }

        if ($result === null) {
            return Response::noContent();
        }

        if (is_int($result) || is_float($result) || is_bool($result) || $result instanceof Stringable) {
            if (is_bool($result)) {
                return Response::text($result ? '1' : '0');
            }

            return Response::text((string) $result);
        }

        throw new InvalidArgumentException('Unsupported handler or middleware return type.');
    }

    /**
     * @param  array<int|string, mixed>|string  $middleware
     * @return array<int, string|object>
     */
    private function normalizeMiddleware(array|string $middleware): array
    {
        $items = is_array($middleware) ? array_values($middleware) : [$middleware];
        $normalized = [];
        foreach ($items as $item) {
            if (! is_string($item) && ! is_object($item)) {
                throw new InvalidArgumentException('Middleware must be a string, object, or array of those.');
            }
            $normalized[] = $item;
        }

        return $normalized;
    }
}
