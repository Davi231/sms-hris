<?php

namespace Tests\Support;

use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;

/** Objek uji yang membawa atribut scope; opsional Approvable (batch/transaksi). */
final class ScopedThing implements Approvable, ScopedResource
{
    public function __construct(
        private readonly array $attributes = [],
        private readonly int $creator = 0,
        private string $status = 'submitted',
    ) {}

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
