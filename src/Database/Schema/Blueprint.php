<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database\Schema;

final class Blueprint
{
    /** @var list<Column> */
    private array $columns = [];

    /** @var list<array{type: string, columns: list<string>}> */
    private array $commands = [];

    public function __construct(
        private readonly string $table,
        ?\Closure $callback = null,
    ) {
        if ($callback !== null) {
            $callback($this);
        }
    }

    public function id(string $column = 'id'): Column
    {
        return $this->increments($column);
    }

    public function increments(string $column): Column
    {
        return $this->addColumn(new Column($column, 'integer', [
            'autoIncrement' => true,
            'primary' => true,
        ]));
    }

    public function bigIncrements(string $column): Column
    {
        return $this->addColumn(new Column($column, 'bigint', [
            'autoIncrement' => true,
            'primary' => true,
        ]));
    }

    public function string(string $column, int $length = 255): Column
    {
        return $this->addColumn(new Column($column, 'string', ['length' => $length]));
    }

    public function text(string $column): Column
    {
        return $this->addColumn(new Column($column, 'text'));
    }

    public function integer(string $column): Column
    {
        return $this->addColumn(new Column($column, 'integer'));
    }

    public function bigInteger(string $column): Column
    {
        return $this->addColumn(new Column($column, 'bigint'));
    }

    public function boolean(string $column): Column
    {
        return $this->addColumn(new Column($column, 'boolean'));
    }

    public function timestamp(string $column): Column
    {
        return $this->addColumn(new Column($column, 'timestamp'));
    }

    public function datetime(string $column): Column
    {
        return $this->addColumn(new Column($column, 'datetime'));
    }

    public function timestamps(): void
    {
        $this->addColumn(new Column('created_at', 'timestamp', ['nullable' => true]));
        $this->addColumn(new Column('updated_at', 'timestamp', ['nullable' => true]));
    }

    /**
     * @param string|list<string> $columns
     */
    public function unique(string|array $columns): void
    {
        $this->commands[] = ['type' => 'unique', 'columns' => $this->normalizeColumns($columns)];
    }

    /**
     * @param string|list<string> $columns
     */
    public function index(string|array $columns): void
    {
        $this->commands[] = ['type' => 'index', 'columns' => $this->normalizeColumns($columns)];
    }

    /**
     * @param string|list<string> $columns
     */
    public function primary(string|array $columns): void
    {
        $this->commands[] = ['type' => 'primary', 'columns' => $this->normalizeColumns($columns)];
    }

    /**
     * @return list<Column>
     */
    public function columns(): array
    {
        return $this->columns;
    }

    /**
     * @return list<array{type: string, columns: list<string>}>
     */
    public function commands(): array
    {
        return $this->commands;
    }

    public function table(): string
    {
        return $this->table;
    }

    private function addColumn(Column $column): Column
    {
        $this->columns[] = $column;

        return $column;
    }

    /**
     * @param string|array<array-key, mixed> $columns
     * @return list<string>
     */
    private function normalizeColumns(string|array $columns): array
    {
        $list = is_string($columns) ? [$columns] : array_values($columns);
        $names = [];
        foreach ($list as $column) {
            if (is_string($column)) {
                $names[] = $column;
            } elseif (is_scalar($column)) {
                $names[] = (string) $column;
            }
        }

        return $names;
    }
}
