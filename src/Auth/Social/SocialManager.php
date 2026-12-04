<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Social;

use Closure;
use InvalidArgumentException;
use Laravel\Brainfuck\Auth\Social\Providers\GithubProvider;
use Laravel\Brainfuck\Auth\Social\Providers\GoogleProvider;
use Laravel\Brainfuck\Http\Client\Client;

/**
 * Resolves OAuth providers from config/services.php.
 */
final class SocialManager
{
    /** @var array<string, Provider> */
    private array $drivers = [];

    /** @var array<string, Closure(Client): Provider> */
    private array $factories = [];

    public function __construct(private readonly Client $http)
    {
    }

    public function driver(?string $name = null): Provider
    {
        $name ??= $this->defaultDriver();

        if (isset($this->drivers[$name])) {
            return $this->drivers[$name];
        }

        if (isset($this->factories[$name])) {
            return $this->drivers[$name] = ($this->factories[$name])($this->http);
        }

        $class = match ($name) {
            'github' => GithubProvider::class,
            'google' => GoogleProvider::class,
            default => throw new InvalidArgumentException("The [{$name}] social driver is not supported."),
        };

        return $this->drivers[$name] = new $class($this->http, $this->config($name));
    }

    /**
     * Register a custom provider factory.
     *
     * @param  Closure(Client): Provider  $factory
     */
    public function extend(string $name, Closure $factory): void
    {
        $this->factories[$name] = $factory;
        unset($this->drivers[$name]);
    }

    public function forget(?string $name = null): void
    {
        if ($name === null) {
            $this->drivers = [];

            return;
        }

        unset($this->drivers[$name]);
    }

    public function defaultDriver(): string
    {
        $name = config('services.default', 'github');

        return is_string($name) && $name !== '' ? $name : 'github';
    }

    /**
     * @return array<string, mixed>
     */
    private function config(string $name): array
    {
        $config = config('services.'.$name, []);

        return is_array($config) ? $config : [];
    }
}
