<?php

namespace App\Modules\Approval\Exceptions;

use App\Support\Audit\AuditImmutableException;

/** Keputusan approval append-only: koreksi lewat transaksi baru atau reversal (F.3). */
class DecisionImmutableException extends AuditImmutableException
{
    public static function make(): self
    {
        return new self('Keputusan approval tidak dapat diubah atau dihapus; koreksi lewat transaksi baru atau reversal.');
    }
}
