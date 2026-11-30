<?php

namespace App\Support\Approval;

use DomainException;

class SelfApprovalException extends DomainException
{
    public static function forActor(int $actorId): self
    {
        return new self("User {$actorId} tidak boleh menyetujui transaksi yang dibuatnya sendiri.");
    }
}
