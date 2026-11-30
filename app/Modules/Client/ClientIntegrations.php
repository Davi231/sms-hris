<?php

namespace App\Modules\Client;

use Closure;

/**
 * Titik sambung CLI dengan modul yang dibangun sesudahnya (PRO, SITE, ASN). Modul pemilik mendaftarkan penyedianya saat boot; selama belum ada,
 * data ditandai "belum tersedia" (null), bukan nol (aturan 12), dan klien hanya terlihat oleh scope company.
 */
class ClientIntegrations
{
    /** @var list<Closure> */
    private array $projects = [];

    /** @var array<string, Closure> */
    private array $summary = [];

    /** @var list<array{0: Closure, 1: Closure}> */
    private array $scope = [];

    /** @var list<Closure> */
    private array $regionSites = [];

    private ?Closure $projectsUsingSites = null;

    /** fn (int $regionId): list<int> site di wilayah itu. */
    public function registerRegionSites(Closure $provider): void
    {
        $this->regionSites[] = $provider;
    }

    /** fn (list<int> $siteIds): list<int> proyek yang memakai (tautan aktif) salah satu site itu. */
    public function registerProjectsUsingSites(Closure $provider): void
    {
        $this->projectsUsingSites = $provider;
    }

    /** @return list<int> */
    public function sitesInRegion(int $regionId): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (Closure $p) => array_values($p($regionId)), $this->regionSites ?: [fn () => []]))));
    }

    /** fn (int $clientId): list<array{id: int, name: string}> proyek AKTIF klien itu (dipakai pemeriksaan penutupan dan dampak). */
    public function registerProjects(Closure $provider): void
    {
        $this->projects[] = $provider;
    }

    /** $key: 'projects_active' | 'employees_placed'. fn (int $clientId, ?array{projects: list<int>, sites: list<int>} $reach): ?int. */
    public function registerSummary(string $key, Closure $provider): void
    {
        $this->summary[$key] = $provider;
    }

    /**
     * $attributes: fn (int $clientId): array atribut scope (project/region => list<int>); $clientIds: fn (string $scopeType, int $ref): list<int> klien yang punya objek itu.
     */
    public function registerScope(Closure $attributes, Closure $clientIds): void
    {
        $this->scope[] = [$attributes, $clientIds];
    }

    public function hasProjectProvider(): bool
    {
        return $this->projects !== [];
    }

    /**
     * @param  array{projects: list<int>, sites: list<int>}|null  $reach  jangkauan pengguna (CLI-004); null = semua, dipakai aturan penutupan
     * @return list<array{id: int, name: string}>
     */
    public function activeProjects(int $clientId, ?array $reach = null): array
    {
        $projects = array_merge(...array_map(fn (Closure $p) => array_values($p($clientId)), $this->projects ?: [fn () => []]));

        if ($reach === null) {
            return $projects;
        }

        $visible = array_merge($reach['projects'], $reach['sites'] !== [] && $this->projectsUsingSites ? ($this->projectsUsingSites)($reach['sites']) : []);

        return array_values(array_filter($projects, fn (array $project) => in_array($project['id'], $visible, false)));
    }

    /**
     * @param  array{projects: list<int>, sites: list<int>}|null  $reach
     * @return array{projects_active: ?int, employees_placed: ?int} null = belum tersedia
     */
    public function summary(int $clientId, ?array $reach = null): array
    {
        $count = fn () => $this->projects ? count($this->activeProjects($clientId, $reach)) : null;

        return [
            // Angka yang dibatasi dihitung dari daftar yang sudah disaring, bukan dari penghitung seluruh klien.
            'projects_active' => $reach === null && isset($this->summary['projects_active']) ? $this->summary['projects_active']($clientId, null) : $count(),
            'employees_placed' => isset($this->summary['employees_placed']) ? $this->summary['employees_placed']($clientId, $reach) : null,
        ];
    }

    /** @return array<string, list<int>> */
    public function scopeAttributes(int $clientId): array
    {
        $merged = [];

        foreach ($this->scope as [$attributes]) {
            foreach ($attributes($clientId) as $type => $ids) {
                $merged[$type] = array_values(array_unique(array_merge($merged[$type] ?? [], (array) $ids)));
            }
        }

        return $merged;
    }

    /** @return list<int> */
    public function clientIdsForScope(string $type, int $ref): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (array $s) => array_values($s[1]($type, $ref)), $this->scope ?: [[null, fn () => []]]))));
    }
}
