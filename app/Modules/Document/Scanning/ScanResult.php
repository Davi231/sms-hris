<?php

namespace App\Modules\Document\Scanning;

final class ScanResult
{
    private function __construct(public readonly string $status, public readonly string $engine, public readonly ?string $detail = null) {}

    public static function clean(string $engine): self
    {
        return new self('clean', $engine);
    }

    public static function infected(string $engine, string $detail): self
    {
        return new self('infected', $engine, $detail);
    }

    /** Pemindaian gagal (bukan berarti berkas bersih): berkas tetap di karantina. */
    public static function error(string $engine, string $detail): self
    {
        return new self('error', $engine, $detail);
    }

    public function isClean(): bool
    {
        return $this->status === 'clean';
    }
}
