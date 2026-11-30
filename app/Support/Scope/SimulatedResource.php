<?php

namespace App\Support\Scope;

use App\Support\Approval\Approvable;

/** Objek rekaan untuk preview hak: atribut scope + (opsional) pembuat dan status transaksi. */
final class SimulatedResource implements Approvable, ScopedResource
{
    /** @param array<string, mixed> $attributes */
    public function __construct(private readonly array $attributes = [], private readonly int $creator = 0, private readonly string $status = 'submitted') {}

    public function scopeAttributes(): array
    {
        return $this->attributes;
    }

    public function creatorId(): int
    {
        return $this->creator;
    }

    public function status(): string
    {
        return $this->status;
    }
}
