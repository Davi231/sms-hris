<?php

namespace App\Modules\Project;

use App\Modules\Project\Contracts\SiteDirectory;
use Closure;

/**
 * Titik sambung PRO dengan modul yang dibangun sesudahnya. SITE mengisi `SiteDirectory`; ASN juga mencegah lepas site dan pemendekan periode;
 * ASN dan MAN mendaftarkan penghalang penutupan:
 * `registerBlockers('assignments'|'manpower_requests'|'open_transactions', fn (int $projectId): list<array{label: string}>)`.
 * Jenis yang belum punya penyedia dilaporkan sebagai "belum diketahui" (bukan nol).
 */
class ProjectIntegrations
{
    public const BLOCKER_KINDS = ['assignments', 'manpower_requests', 'open_transactions'];

    private ?SiteDirectory $sites = null;

    /** @var array<string, list<Closure>> */
    private array $blockers = [];

    /** @var list<Closure> */
    private array $siteUsage = [];

    /** @var list<Closure> */
    private array $endGuards = [];

    /** fn (int $projectId, int $siteId): int jumlah data berjalan yang masih memakai site itu pada proyek. */
    public function registerSiteUsage(Closure $counter): void
    {
        $this->siteUsage[] = $counter;
    }

    public function siteUsage(int $projectId, int $siteId): int
    {
        return array_sum(array_map(fn (Closure $c) => (int) $c($projectId, $siteId), $this->siteUsage));
    }

    /** fn (int $projectId, string $endDate): int jumlah data yang periodenya melewati tanggal selesai proyek yang diusulkan. */
    public function registerEndDateGuard(Closure $counter): void
    {
        $this->endGuards[] = $counter;
    }

    public function beyondEndDate(int $projectId, string $endDate): int
    {
        return array_sum(array_map(fn (Closure $c) => (int) $c($projectId, $endDate), $this->endGuards));
    }

    public function registerSiteDirectory(SiteDirectory $directory): void
    {
        $this->sites = $directory;
    }

    public function siteDirectory(): ?SiteDirectory
    {
        return $this->sites;
    }

    public function registerBlockers(string $kind, Closure $provider): void
    {
        $this->blockers[$kind][] = $provider;
    }

    /**
     * @return array{known: array<string, list<array{label: string}>>, unknown: list<string>}
     */
    public function blockers(int $projectId): array
    {
        $known = [];
        $unknown = [];

        foreach (self::BLOCKER_KINDS as $kind) {
            if (! isset($this->blockers[$kind])) {
                $unknown[] = $kind;

                continue;
            }

            $known[$kind] = array_merge(...array_map(fn (Closure $p) => array_values($p($projectId)), $this->blockers[$kind]));
        }

        return ['known' => $known, 'unknown' => $unknown];
    }
}
