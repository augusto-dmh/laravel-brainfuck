<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support;

use Closure;
use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use RuntimeException;

/**
 * A small service container with constructor autowiring.
 *
 * Bindings may be closures, class names or already-built instances. Shared
 * bindings are resolved once; everything else is rebuilt on every make().
 */
final class Container
{
    /** @var array<string, array{concrete: Closure|string|null, shared: bool}> */
    private array $bindings = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    public function bind(string $abstract, Closure|string|null $concrete = null, bool $shared = false): void
    {
        unset($this->instances[$abstract]);

        $this->bindings[$abstract] = [
            'concrete' => $concrete,
            'shared' => $shared,
        ];
    }

    public function singleton(string $abstract, Closure|string|null $concrete = null): void
    {
        $this->bind($abstract, $concrete, true);
    }

    public function instance(string $abstract, mixed $instance): mixed
    {
        $this->instances[$abstract] = $instance;

        return $instance;
    }

    public function has(string $abstract): bool
    {
        return array_key_exists($abstract, $this->instances)
            || array_key_exists($abstract, $this->bindings)
            || class_exists($abstract);
    }

    public function make(string $abstract): mixed
    {
        if (array_key_exists($abstract, $this->instances)) {
            return $this->instances[$abstract];
        }

        $binding = $this->bindings[$abstract] ?? null;
        $concrete = $binding['concrete'] ?? $abstract;

        $resolved = $concrete instanceof Closure
            ? $concrete($this)
            : $this->build($concrete);

        if ($binding !== null && $binding['shared']) {
            $this->instances[$abstract] = $resolved;
        }

        return $resolved;
    }

    /**
     * Call any callable, resolving its type-hinted parameters from the
     * container. Explicit $parameters win, keyed by parameter name.
     *
     * @param array<string, mixed> $parameters
     */
    public function call(callable $callable, array $parameters = []): mixed
    {
        $reflection = $this->reflectCallable($callable);
        $arguments = $this->resolveParameters($reflection->getParameters(), $parameters);

        return $callable(...$arguments);
    }

    /**
     * @param  list<\ReflectionParameter>  $parameters
     * @param  array<string, mixed>  $overrides
     * @return list<mixed>
     */
    private function resolveParameters(array $parameters, array $overrides = []): array
    {
        $arguments = [];

        foreach ($parameters as $parameter) {
            $name = $parameter->getName();

            if (array_key_exists($name, $overrides)) {
                $arguments[] = $overrides[$name];

                continue;
            }

            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                $arguments[] = $this->make($type->getName());

                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();

                continue;
            }

            if ($parameter->allowsNull()) {
                $arguments[] = null;

                continue;
            }

            throw new RuntimeException(
                "Unresolvable dependency [\${$name}] in [{$parameter->getDeclaringClass()?->getName()}]"
            );
        }

        return $arguments;
    }

    private function build(string $concrete): object
    {
        if (! class_exists($concrete)) {
            throw new RuntimeException("Target [{$concrete}] is not instantiable.");
        }

        $reflection = new ReflectionClass($concrete);

        if (! $reflection->isInstantiable()) {
            throw new RuntimeException("Target [{$concrete}] is not instantiable.");
        }

        $constructor = $reflection->getConstructor();

        if ($constructor === null) {
            return $reflection->newInstance();
        }

        return $reflection->newInstanceArgs($this->resolveParameters($constructor->getParameters()));
    }

    private function reflectCallable(callable $callable): ReflectionFunction|ReflectionMethod
    {
        if (is_array($callable)) {
            $target = $callable[0];
            $method = $callable[1];

            return new ReflectionMethod(
                is_object($target) ? $target : (string) $target,
                (string) $method,
            );
        }

        if (is_object($callable) && ! $callable instanceof Closure) {
            return new ReflectionMethod($callable, '__invoke');
        }

        if (! is_string($callable) && ! $callable instanceof Closure) {
            throw new RuntimeException('Unsupported callable type.');
        }

        return new ReflectionFunction($callable);
    }
}
