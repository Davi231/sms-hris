<?php

namespace App\Support\Audit;

use Illuminate\Support\Str;

/** Satu ID per request/proses yang mengikat semua event audit dari satu operasi. */
class CorrelationId
{
    private ?string $id = null;

    public function get(): string
    {
        return $this->id ??= (string) Str::uuid();
    }

    public function reset(): void
    {
        $this->id = null;
    }
}
