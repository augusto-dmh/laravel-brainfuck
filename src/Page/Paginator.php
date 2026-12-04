<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Page;

use InvalidArgumentException;
use JsonSerializable;

/**
 * A page of results with the metadata a view or an API needs.
 *
 * URLs preserve the original query string and replace only the page number.
 */
final class Paginator implements JsonSerializable
{
    /**
     * @param  list<mixed>  $items
     * @param  array<string, mixed>  $query
     */
    public function __construct(
        private readonly array $items,
        private readonly int $total,
        private readonly int $perPage,
        private readonly int $currentPage = 1,
        private readonly string $path = '',
        private readonly array $query = [],
    ) {
        if ($perPage < 1) {
            throw new InvalidArgumentException('Items per page must be at least one.');
        }

        if ($currentPage < 1) {
            throw new InvalidArgumentException('The current page must be at least one.');
        }
    }

    /**
     * @param  list<mixed>  $items
     * @param  array<string, mixed>  $query
     */
    public static function make(
        array $items,
        int $total,
        int $perPage = 15,
        int $currentPage = 1,
        string $path = '',
        array $query = [],
    ): self {
        return new self($items, $total, $perPage, $currentPage, $path, $query);
    }

    /**
     * @return list<mixed>
     */
    public function items(): array
    {
        return $this->items;
    }

    public function total(): int
    {
        return $this->total;
    }

    public function perPage(): int
    {
        return $this->perPage;
    }

    public function currentPage(): int
    {
        return $this->currentPage;
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function hasMorePages(): bool
    {
        return $this->currentPage < $this->lastPage();
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function from(): ?int
    {
        return $this->items === [] ? null : ($this->currentPage - 1) * $this->perPage + 1;
    }

    public function to(): ?int
    {
        return $this->items === [] ? null : ($this->currentPage - 1) * $this->perPage + count($this->items);
    }

    public function url(int $page): string
    {
        $query = $this->query;
        $query['page'] = $page;
        $queryString = http_build_query($query);
        $path = $this->path === '' ? '' : $this->path;

        return $queryString === '' ? $path : $path.'?'.$queryString;
    }

    /**
     * @return list<array{page: int, url: string, active: bool}>
     */
    public function links(): array
    {
        $links = [];

        for ($page = 1; $page <= $this->lastPage(); $page++) {
            $links[] = [
                'page' => $page,
                'url' => $this->url($page),
                'active' => $page === $this->currentPage,
            ];
        }

        return $links;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'data' => $this->items,
            'current_page' => $this->currentPage,
            'last_page' => $this->lastPage(),
            'per_page' => $this->perPage,
            'total' => $this->total,
            'from' => $this->from(),
            'to' => $this->to(),
            'links' => $this->links(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
