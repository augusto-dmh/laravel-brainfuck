<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database;

use InvalidArgumentException;
use Laravel\Brainfuck\Page\Paginator;

final class QueryBuilder
{
    private const OPERATORS = ['=', '!=', '<>', '<', '>', '<=', '>=', 'like', 'not like'];

    /** @var list<string> */
    private array $columns = ['*'];

    /** @var list<array{boolean: string, sql: string, bindings: list<mixed>}> */
    private array $wheres = [];

    /** @var list<array{column: string, direction: string}> */
    private array $orders = [];

    private ?int $limit = null;

    private ?int $offset = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly string $table,
    ) {
    }

    /**
     * @param  list<string>|string  $columns
     */
    public function select(string|array $columns = ['*']): self
    {
        if (is_string($columns)) {
            $columns = [$columns];
        }

        if ($columns === []) {
            throw new InvalidArgumentException('At least one column must be selected.');
        }

        $this->columns = $columns;

        return $this;
    }

    public function where(string $column, mixed $operator = null, mixed $value = null): self
    {
        return $this->addFlexibleWhere('and', func_num_args(), $column, $operator, $value);
    }

    public function orWhere(string $column, mixed $operator = null, mixed $value = null): self
    {
        return $this->addFlexibleWhere('or', func_num_args(), $column, $operator, $value);
    }

    /**
     * @param  list<mixed>  $values
     */
    public function whereIn(string $column, array $values): self
    {
        if ($values === []) {
            $this->addWhere('and', '1 = 0', []);

            return $this;
        }

        $placeholders = implode(', ', array_fill(0, count($values), '?'));
        $this->addWhere(
            'and',
            $this->connection->quote($column).' in ('.$placeholders.')',
            $values,
        );

        return $this;
    }

    public function whereNull(string $column): self
    {
        $this->addWhere('and', $this->connection->quote($column).' is null', []);

        return $this;
    }

    public function whereNotNull(string $column): self
    {
        $this->addWhere('and', $this->connection->quote($column).' is not null', []);

        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): self
    {
        $normalized = strtolower(trim($direction));
        if ($normalized !== 'asc' && $normalized !== 'desc') {
            throw new InvalidArgumentException('Order direction must be "asc" or "desc".');
        }

        $this->orders[] = ['column' => $column, 'direction' => $normalized];

        return $this;
    }

    public function limit(int $value): self
    {
        if ($value < 0) {
            throw new InvalidArgumentException('Limit must be greater than or equal to 0.');
        }

        $this->limit = $value;

        return $this;
    }

    public function offset(int $value): self
    {
        if ($value < 0) {
            throw new InvalidArgumentException('Offset must be greater than or equal to 0.');
        }

        $this->offset = $value;

        return $this;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function get(): array
    {
        [$sql, $bindings] = $this->compileSelect($this->columns, $this->limit, $this->offset);

        return $this->connection->select($sql, $bindings);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function first(): ?array
    {
        return $this->firstRow($this->columns);
    }

    public function value(string $column): mixed
    {
        $row = $this->firstRow([$column]);
        if ($row === null) {
            return null;
        }

        return $row[$column] ?? (array_values($row)[0] ?? null);
    }

    public function count(): int
    {
        [$sql, $bindings] = $this->appendWheres(
            'select count(*) as aggregate from '.$this->connection->quote($this->table),
        );

        $rows = $this->connection->select($sql, $bindings);
        $value = $rows[0]['aggregate'] ?? 0;

        return is_numeric($value) ? (int) $value : 0;
    }

    public function exists(): bool
    {
        [$sql, $bindings] = $this->appendWheres(
            'select 1 from '.$this->connection->quote($this->table),
        );

        return $this->connection->select($sql.' limit 1', $bindings) !== [];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function insert(array $values): bool
    {
        [$sql, $bindings] = $this->compileInsert($values);

        return $this->connection->statement($sql, $bindings) > 0;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function insertGetId(array $values): int
    {
        [$sql, $bindings] = $this->compileInsert($values);
        $this->connection->statement($sql, $bindings);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        if ($values === []) {
            throw new InvalidArgumentException('Cannot update without values.');
        }

        $sets = [];
        $bindings = [];
        foreach ($values as $column => $value) {
            $sets[] = $this->connection->quote($column).' = ?';
            $bindings[] = $value;
        }

        [$sql, $whereBindings] = $this->appendWheres(
            'update '.$this->connection->quote($this->table).' set '.implode(', ', $sets),
        );
        foreach ($whereBindings as $binding) {
            $bindings[] = $binding;
        }

        return $this->connection->statement($sql, $bindings);
    }

    public function delete(): int
    {
        [$sql, $bindings] = $this->appendWheres(
            'delete from '.$this->connection->quote($this->table),
        );

        return $this->connection->statement($sql, $bindings);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function paginate(int $perPage = 15, ?int $page = null, string $path = '', array $query = []): Paginator
    {
        $page = max(1, $page ?? 1);
        $total = $this->count();
        $items = (clone $this)->limit($perPage)->offset(($page - 1) * $perPage)->get();

        return new Paginator($items, $total, $perPage, $page, $path, $query);
    }

    public function toSql(): string
    {
        [$sql] = $this->compileSelect($this->columns, $this->limit, $this->offset);

        return $sql;
    }

    private function addFlexibleWhere(
        string $boolean,
        int $argumentCount,
        string $column,
        mixed $operator,
        mixed $value,
    ): self {
        if ($argumentCount <= 2) {
            if ($argumentCount === 1 || $operator === null) {
                $this->addWhere($boolean, $this->connection->quote($column).' is null', []);

                return $this;
            }

            $value = $operator;
            $operator = '=';
        }

        $normalized = $this->normalizeOperator($operator);

        if ($value === null) {
            if ($normalized === '=') {
                $this->addWhere($boolean, $this->connection->quote($column).' is null', []);

                return $this;
            }
            if ($normalized === '!=' || $normalized === '<>') {
                $this->addWhere($boolean, $this->connection->quote($column).' is not null', []);

                return $this;
            }
        }

        $this->addWhere($boolean, $this->connection->quote($column).' '.$normalized.' ?', [$value]);

        return $this;
    }

    private function normalizeOperator(mixed $operator): string
    {
        if (is_string($operator)) {
            $normalized = strtolower(trim($operator));
            if (in_array($normalized, self::OPERATORS, true)) {
                return $normalized;
            }
        }

        throw new InvalidArgumentException(sprintf(
            'Invalid operator; expected one of [%s].',
            implode(', ', self::OPERATORS),
        ));
    }

    /**
     * @param  list<mixed>  $bindings
     */
    private function addWhere(string $boolean, string $sql, array $bindings): void
    {
        $this->wheres[] = ['boolean' => $boolean, 'sql' => $sql, 'bindings' => $bindings];
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    private function compileWheres(): array
    {
        $sql = '';
        $bindings = [];

        foreach ($this->wheres as $index => $where) {
            if ($index > 0) {
                $sql .= $where['boolean'] === 'or' ? ' or ' : ' and ';
            }
            $sql .= $where['sql'];
            foreach ($where['bindings'] as $binding) {
                $bindings[] = $binding;
            }
        }

        return [$sql, $bindings];
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    private function appendWheres(string $sql): array
    {
        [$whereSql, $bindings] = $this->compileWheres();
        if ($whereSql === '') {
            return [$sql, []];
        }

        return [$sql.' where '.$whereSql, $bindings];
    }

    /**
     * @param  list<string>  $columns
     */
    private function compileColumns(array $columns): string
    {
        $quoted = [];
        foreach ($columns as $column) {
            $quoted[] = $this->connection->quote($column);
        }

        return implode(', ', $quoted);
    }

    /**
     * @param  list<string>  $columns
     * @return array{0: string, 1: list<mixed>}
     */
    private function compileSelect(array $columns, ?int $limit, ?int $offset): array
    {
        [$sql, $bindings] = $this->appendWheres(
            'select '.$this->compileColumns($columns).' from '.$this->connection->quote($this->table),
        );

        if ($this->orders !== []) {
            $parts = [];
            foreach ($this->orders as $order) {
                $parts[] = $this->connection->quote($order['column']).' '.$order['direction'];
            }
            $sql .= ' order by '.implode(', ', $parts);
        }

        if ($offset !== null && $limit === null) {
            $sql .= ' limit '.PHP_INT_MAX.' offset '.$offset;
        } else {
            if ($limit !== null) {
                $sql .= ' limit '.$limit;
            }
            if ($offset !== null) {
                $sql .= ' offset '.$offset;
            }
        }

        return [$sql, $bindings];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{0: string, 1: list<mixed>}
     */
    private function compileInsert(array $values): array
    {
        if ($values === []) {
            throw new InvalidArgumentException('Cannot insert without values.');
        }

        $columns = [];
        $placeholders = [];
        $bindings = [];
        foreach ($values as $column => $value) {
            $columns[] = $this->connection->quote($column);
            $placeholders[] = '?';
            $bindings[] = $value;
        }

        $sql = 'insert into '.$this->connection->quote($this->table)
            .' ('.implode(', ', $columns).') values ('.implode(', ', $placeholders).')';

        return [$sql, $bindings];
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, mixed>|null
     */
    private function firstRow(array $columns): ?array
    {
        $currentLimit = $this->limit;
        $limit = $currentLimit === null ? 1 : min($currentLimit, 1);
        [$sql, $bindings] = $this->compileSelect($columns, $limit, $this->offset);
        $rows = $this->connection->select($sql, $bindings);

        return $rows[0] ?? null;
    }
}
