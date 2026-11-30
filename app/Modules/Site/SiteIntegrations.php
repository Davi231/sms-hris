<?php

namespace App\Modules\Site;

use Closure;

/**
 * Titik sambung SITE dengan modul yang memakai site (ASN; kelak SHF). Penonaktifan ditolak selama salah satu penyedia melaporkan data
 * yang belum selesai: `registerOpenUsage(fn (int $siteId): int)`.
 */
class SiteIntegrations
{
    /** @var list<Closure> */
    private array $openUsage = [];

    public function registerOpenUsage(Closure $counter): void
    {
        $this->openUsage[] = $counter;
    }

    public function openUsage(int $siteId): int
    {
        return array_sum(array_map(fn (Closure $c) => (int) $c($siteId), $this->openUsage));
    }
}
