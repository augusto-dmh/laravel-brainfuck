<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database\Schema;

final class Column
{
    /** @var array<string, mixed> */
    private array $options;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        private readonly string $name,
        private readonly string $type,
        array $options = [],
    ) {
        $this->options = $options;
    }

    public function nullable(bool $value = true): self
    {
        $this->options['nullable'] = $value;

        return $this;
    }

    public function default(mixed $value): self
    {
        $this->options['default'] = $value;

        return $this;
    }

    public function unique(): self
    {
        $this->options['unique'] = true;

        return $this;
    }

    public function index(): self
    {
        $this->options['index'] = true;

        return $this;
    }

    public function primary(): self
    {
        $this->options['primary'] = true;

        return $this;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function type(): string
    {
        return $this->type;
    }

    /**
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return $this->options;
    }
}
