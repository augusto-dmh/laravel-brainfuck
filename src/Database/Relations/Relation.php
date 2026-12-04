<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database\Relations;

use Laravel\Brainfuck\Database\Model;

/**
 * Shared behaviour for model relationships.
 */
abstract class Relation
{
    public function __construct(
        protected readonly Model $parent,
    ) {
    }

    /** @return mixed */
    abstract public function getResults(): mixed;

    public function getParent(): Model
    {
        return $this->parent;
    }
}
