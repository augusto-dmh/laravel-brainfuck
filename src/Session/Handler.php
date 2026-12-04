<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Session;

/**
 * Session persistence contract. Handlers store the serialized attribute bag
 * under the session identifier.
 */
interface Handler
{
    /**
     * @return array<string, mixed>|null
     */
    public function read(string $id): ?array;

    /**
     * @param array<string, mixed> $data
     */
    public function write(string $id, array $data): void;

    public function destroy(string $id): void;

    public function gc(int $lifetime): int;
}
