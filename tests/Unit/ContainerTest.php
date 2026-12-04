<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Support\Container;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ContainerTest extends TestCase
{
    public function testBindResolvesFreshInstances(): void
    {
        $container = new Container();
        $container->bind('answer', fn (): int => 42);

        self::assertSame(42, $container->make('answer'));
    }

    public function testSingletonsResolveOnce(): void
    {
        $container = new Container();
        $container->singleton('object', fn (): object => new \stdClass());

        self::assertSame($container->make('object'), $container->make('object'));
    }

    public function testInstancesWinOverBindings(): void
    {
        $container = new Container();
        $value = new \stdClass();
        $container->instance('value', $value);

        self::assertTrue($container->has('value'));
        self::assertSame($value, $container->make('value'));
    }

    public function testConstructorAutowiring(): void
    {
        $container = new Container();
        $container->singleton(ContainerDependency::class, fn (): ContainerDependency => new ContainerDependency('wired'));

        $resolved = $container->make(ContainerConsumer::class);

        self::assertSame('wired', $resolved->dependency->value);
    }

    public function testMethodInjectionAndOverrides(): void
    {
        $container = new Container();
        $container->bind(ContainerDependency::class, fn (): ContainerDependency => new ContainerDependency('injected'));

        $result = $container->call(
            static fn (ContainerDependency $dependency, int $amount = 1): string => $dependency->value.':'.$amount,
            ['amount' => 7],
        );

        self::assertSame('injected:7', $result);
    }

    public function testMissingClassThrows(): void
    {
        $container = new Container();

        $this->expectException(RuntimeException::class);
        $container->make('Nope\\Does\\Not\\Exist');
    }
}

final class ContainerDependency
{
    public function __construct(public readonly string $value)
    {
    }
}

final class ContainerConsumer
{
    public function __construct(public readonly ContainerDependency $dependency)
    {
    }
}
