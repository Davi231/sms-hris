<?php

namespace App\Modules\Project\Contracts;

use App\Models\User;
use Carbon\CarbonInterface;

/** Direktori site yang diisi modul SITE. Tanpa penyedia, PRO menandai data site "belum tersedia". */
interface SiteDirectory
{
    public function exists(int $siteId): bool;

    /** Site aktif pada tanggal itu (belum nonaktif, mis. SITE-004). */
    public function isActive(int $siteId, CarbonInterface $on): bool;

    public function name(int $siteId): ?string;

    /** @param list<int> $siteIds @return array<int, string> id => nama, urut nama */
    public function names(array $siteIds): array;

    /** Boleh ditautkan pengguna ini? Hanya lewat akses site berscope company, wilayah, atau site (bukan lewat proyek). */
    public function canLink(User $actor, int $siteId): bool;

    /** @return array<int, string> id => nama, site yang dapat ditautkan pengguna ini pada tanggal itu (untuk pilihan di UI) */
    public function options(CarbonInterface $on, User $actor): array;
}
