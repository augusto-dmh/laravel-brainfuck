<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database\Relations;

use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\ModelQuery;

/**
 * One-to-many relationship where the foreign key lives on the related model.
 */
final class HasMany extends Relation
{
    /** @param class-string<Model> $related */
    public function __construct(
        Model $parent,
        private readonly string $related,
        private readonly string $foreignKey,
        private readonly string $localKey,
    ) {
        parent::__construct($parent);
    }

    public function getQuery(): ModelQuery
    {
        $class = $this->related;

        return $class::query()->where(
            $this->foreignKey,
            $this->parent->getAttribute($this->localKey),
        );
    }

    /** @return list<Model> */
    public function get(): array
    {
        return $this->getQuery()->get();
    }

    public function first(): ?Model
    {
        return $this->getQuery()->first();
    }

    public function count(): int
    {
        return $this->getQuery()->count();
    }

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes = []): Model
    {
        $attributes[$this->foreignKey] = $this->parent->getAttribute($this->localKey);

        return $this->getQuery()->create($attributes);
    }

    /** @return list<Model> */
    public function getResults(): array
    {
        return $this->get();
    }
}
