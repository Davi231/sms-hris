<?php

namespace Tests\Support;

use App\Support\Approval\Approvable;

/** Transaksi uji untuk guard approval. */
final class FakeApprovable implements Approvable
{
    public function __construct(private readonly int $creatorId, private string $status = 'submitted') {}

    public function creatorId(): int
    {
        return $this->creatorId;
    }

    public function status(): string
    {
        return $this->status;
    }
}
