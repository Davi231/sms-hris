<?php

namespace App\Support\Audit;

use LogicException;

class AuditImmutableException extends LogicException
{
    public static function make(): self
    {
        return new self('audit_logs bersifat append-only: tidak dapat diubah atau dihapus.');
    }
}
