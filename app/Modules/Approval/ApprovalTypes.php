<?php

namespace App\Modules\Approval;

use Illuminate\Support\Facades\Lang;

/**
 * Registri jenis transaksi yang boleh memakai approval. Modul domain mendaftarkan jenisnya saat boot
 * (mis. payroll.batch, manpower.request). Label lewat terjemahan apr::apr.types.<key> (fallback: kunci).
 */
class ApprovalTypes
{
    /** @var array<string, true> */
    private array $types = [];

    public function register(string $key): void
    {
        $this->types[$key] = true;
    }

    public function has(string $key): bool
    {
        return isset($this->types[$key]);
    }

    /** @return list<string> */
    public function all(): array
    {
        return array_keys($this->types);
    }

    public function label(string $key): string
    {
        return Lang::has("apr::apr.types.{$key}") ? __("apr::apr.types.{$key}") : $key;
    }
}
