<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Mail;

use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Mail\Transports\ArrayTransport;
use Laravel\Brainfuck\Mail\Transports\LogTransport;
use Laravel\Brainfuck\Mail\Transports\SmtpTransport;
use RuntimeException;

/**
 * Resolves configured mailers into Mailer instances.
 */
final class MailManager
{
    /** @var array<string, Mailer> */
    private array $mailers = [];

    public function __construct(private readonly Application $application)
    {
    }

    public function mailer(?string $name = null): Mailer
    {
        $name ??= $this->defaultMailer();

        if (isset($this->mailers[$name])) {
            return $this->mailers[$name];
        }

        return $this->mailers[$name] = $this->createMailer($name);
    }

    public function defaultMailer(): string
    {
        $name = $this->application->config()->get('mail.default', 'log');

        return is_string($name) && $name !== '' ? $name : 'log';
    }

    public function forgetMailer(?string $name = null): void
    {
        unset($this->mailers[$name ?? $this->defaultMailer()]);
    }

    public function fromAddress(): ?string
    {
        $address = $this->application->config()->get('mail.from.address');

        return is_string($address) && $address !== '' ? $address : null;
    }

    public function fromName(): ?string
    {
        $name = $this->application->config()->get('mail.from.name');

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * Forward mailer calls (to, cc, send, ...) to the default mailer.
     *
     * @param array<int, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->mailer()->{$method}(...$arguments);
    }

    private function createMailer(string $name): Mailer
    {
        $config = $this->application->config()->get('mail.mailers.'.$name);

        if (! is_array($config)) {
            throw new RuntimeException("Mailer [{$name}] is not configured.");
        }

        $transport = $config['transport'] ?? $name;

        return new Mailer(
            $this->createTransport($name, $transport, $config),
            $this->fromAddress(),
            $this->fromName(),
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createTransport(string $mailer, mixed $transport, array $config): Transport
    {
        return match ($transport) {
            'array' => new ArrayTransport(),
            'log' => new LogTransport($this->path($config)),
            'smtp' => new SmtpTransport(
                $this->string($config['host'] ?? null) ?? '127.0.0.1',
                $this->integer($config['port'] ?? null) ?? 25,
                $this->string($config['username'] ?? null),
                $this->string($config['password'] ?? null),
                $this->string($config['encryption'] ?? null),
                $this->integer($config['timeout'] ?? null) ?? 10,
                $this->string($config['hostname'] ?? null),
            ),
            default => throw new RuntimeException("Unsupported mail transport [{$transport}] for mailer [{$mailer}]."),
        };
    }

    /**
     * @param array<string, mixed> $config
     */
    private function path(array $config): string
    {
        $path = $config['path'] ?? null;

        if (is_string($path) && $path !== '') {
            return $this->absolute($path);
        }

        return $this->application->basePath('storage/logs/mail.log');
    }

    private function absolute(string $path): string
    {
        if (preg_match('#^([A-Za-z]:|/)#', $path) === 1) {
            return $path;
        }

        return $this->application->basePath($path);
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function integer(mixed $value): ?int
    {
        return is_int($value) && $value > 0 ? $value : (is_numeric($value) && (int) $value > 0 ? (int) $value : null);
    }
}
