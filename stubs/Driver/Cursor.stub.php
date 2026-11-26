<?php

namespace MongoDB\Driver;

use MongoDB\BSON\Int64;

/**
 * @template-covariant TValue of array|object
 *
 * @template-implements CursorInterface<TValue>
 */
final class Cursor implements CursorInterface
{
    /**
     * @return TValue|null
     * @psalm-ignore-nullable-return
     */
    public function current(): array|object|null
    {
    }

    public function next(): void
    {
    }

    /** @psalm-ignore-nullable-return */
    public function key(): ?int
    {
    }

    public function valid(): bool
    {
    }

    public function rewind(): void
    {
    }

    /** @return array<TValue> */
    final public function toArray(): array
    {
    }

    final public function getId(): Int64
    {
    }

    final public function getServer(): Server
    {
    }

    final public function isDead(): bool
    {
    }

    final public function setTypeMap(array $typemap): void
    {
    }
}
