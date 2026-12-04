<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database;

/**
 * Builds model instances from a definition, for tests and seeders.
 *
 *     final class PostFactory extends Factory
 *     {
 *         protected string $model = Post::class;
 *
 *         public function definition(): array
 *         {
 *             return ['title' => 'A post', 'body' => 'Body'];
 *         }
 *     }
 *
 *     PostFactory::new()->state(['title' => 'Pinned'])->create();
 *
 * @phpstan-consistent-constructor
 */
abstract class Factory
{
    protected string $model = '';

    /** @var list<array<string, mixed>> */
    private array $states = [];

    private int $count = 1;

    /**
     * @return array<string, mixed>
     */
    abstract public function definition(): array;

    public static function new(int $count = 1): static
    {
        $factory = new static();

        if ($count > 1) {
            $factory->count = $count;
        }

        return $factory;
    }

    public function count(int $count): static
    {
        $clone = clone $this;
        $clone->count = max(1, $count);

        return $clone;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function state(array $attributes): static
    {
        $clone = clone $this;
        $clone->states[] = $attributes;

        return $clone;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function make(array $attributes = []): Model
    {
        $class = $this->modelClass();

        return $class::make($this->values($attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes = []): Model
    {
        $class = $this->modelClass();

        return $class::create($this->values($attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<Model>
     */
    public function createMany(array $attributes = []): array
    {
        $models = [];

        for ($index = 0; $index < $this->count; $index++) {
            $models[] = $this->create($attributes);
        }

        return $models;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function values(array $attributes = []): array
    {
        $values = array_merge($this->definition(), ...$this->states);

        return array_merge($values, $attributes);
    }

    /**
     * @return class-string<Model>
     */
    private function modelClass(): string
    {
        $class = $this->model;

        if (! is_subclass_of($class, Model::class)) {
            throw new \RuntimeException(
                'The factory ['.static::class."] must set \$model to a model class, [{$class}] given.",
            );
        }

        return $class;
    }
}
