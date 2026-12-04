<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database\Relations;

use Laravel\Brainfuck\Database\Model;

/**
 * Inverse relationship where the foreign key lives on the parent model.
 */
final class BelongsTo extends Relation
{
    /** @param class-string<Model> $related */
    public function __construct(
        Model $parent,
        private readonly string $related,
        private readonly string $foreignKey,
        private readonly string $ownerKey,
    ) {
        parent::__construct($parent);
    }

    public function getQuery(): \Laravel\Brainfuck\Database\ModelQuery
    {
        $class = $this->related;

        return $class::query()->where(
            $this->ownerKey,
            $this->parent->getAttribute($this->foreignKey),
        );
    }

    public function get(): ?Model
    {
        return $this->getQuery()->first();
    }

    public function getResults(): ?Model
    {
        return $this->get();
    }

    public function associate(Model $model): Model
    {
        $this->parent->setAttribute(
            $this->foreignKey,
            $model->getAttribute($this->ownerKey),
        );

        return $this->parent;
    }

    public function dissociate(): Model
    {
        $this->parent->setAttribute($this->foreignKey, null);

        return $this->parent;
    }
}
