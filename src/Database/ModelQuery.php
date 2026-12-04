<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database;

use Laravel\Brainfuck\Page\Paginator;

/**
 * A fluent query scoped to one model class.
 *
 * Every terminal operation hydrates models instead of returning raw arrays.
 */
final class ModelQuery
{
    public function __construct(
        private readonly Model $model,
        private QueryBuilder $query,
    ) {
    }

    public function where(string $column, mixed $operator = null, mixed $value = null): self
    {
        $arguments = func_num_args();

        if ($arguments === 2) {
            $this->query->where($column, $operator);
        } elseif ($arguments >= 3) {
            $this->query->where($column, $operator, $value);
        } else {
            $this->query->where($column);
        }

        return $this;
    }

    public function orWhere(string $column, mixed $operator = null, mixed $value = null): self
    {
        $arguments = func_num_args();

        if ($arguments === 2) {
            $this->query->orWhere($column, $operator);
        } elseif ($arguments >= 3) {
            $this->query->orWhere($column, $operator, $value);
        } else {
            $this->query->orWhere($column);
        }

        return $this;
    }

    /** @param list<mixed> $values */
    public function whereIn(string $column, array $values): self
    {
        $this->query->whereIn($column, $values);

        return $this;
    }

    public function whereNull(string $column): self
    {
        $this->query->whereNull($column);

        return $this;
    }

    public function whereNotNull(string $column): self
    {
        $this->query->whereNotNull($column);

        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): self
    {
        $this->query->orderBy($column, $direction);

        return $this;
    }

    public function limit(int $value): self
    {
        $this->query->limit($value);

        return $this;
    }

    public function offset(int $value): self
    {
        $this->query->offset($value);

        return $this;
    }

    /** @param string|array<int, string> $columns */
    public function select(string|array $columns = ['*']): self
    {
        /** @var string|list<string> $normalized */
        $normalized = $columns;
        $this->query->select($normalized);

        return $this;
    }

    /** @return list<Model> */
    public function get(): array
    {
        $class = $this->model::class;

        return array_map(
            static fn (array $row): Model => $class::hydrate($row),
            $this->query->get(),
        );
    }

    public function first(): ?Model
    {
        $row = $this->query->first();

        return $row === null ? null : $this->model::hydrate($row);
    }

    public function find(int|string $key): ?Model
    {
        return $this->where($this->model->getKeyName(), $key)->first();
    }

    public function value(string $column): mixed
    {
        return $this->query->value($column);
    }

    public function count(): int
    {
        return $this->query->count();
    }

    public function exists(): bool
    {
        return $this->query->exists();
    }

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes = []): Model
    {
        $class = $this->model::class;
        $model = $class::make($attributes);
        $model->save();

        return $model;
    }

    /** @param array<string, mixed> $attributes */
    public function update(array $attributes): int
    {
        return $this->query->update($attributes);
    }

    public function delete(): int
    {
        return $this->query->delete();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function paginate(int $perPage = 15, ?int $page = null, string $path = '', array $query = []): Paginator
    {
        $page = max(1, $page ?? 1);
        $total = $this->query->count();
        $rows = (clone $this->query)->limit($perPage)->offset(($page - 1) * $perPage)->get();

        $class = $this->model::class;
        $items = [];

        foreach ($rows as $row) {
            $items[] = $class::hydrate($row);
        }

        return new Paginator($items, $total, $perPage, $page, $path, $query);
    }

    public function toSql(): string
    {
        return $this->query->toSql();
    }

    public function getQuery(): QueryBuilder
    {
        return $this->query;
    }

    public function getModel(): Model
    {
        return $this->model;
    }
}
