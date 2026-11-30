<?php

namespace App\Modules\Document;

/** Jenis pemilik dokumen yang sah. Modul domain (EMP, CTR, CAR) mendaftarkan jenisnya saat boot; jenis tak dikenal ditolak. */
class DocumentOwners
{
    /** @var array<string, true> */
    private array $types = ['user' => true];

    /** @var array<string, \Closure> */
    private array $resolvers = [];

    /** $resolver (opsional): fn (int $ownerId): ?array dengan kunci unit_id/region_id/project_id/site_id/owner_user_id; diputuskan di SERVER, bukan dari klien. */
    public function register(string $type, ?\Closure $resolver = null): void
    {
        $this->types[$type] = true;

        if ($resolver !== null) {
            $this->resolvers[$type] = $resolver;
        }
    }

    /** @return array<string, int|null>|null null bila pemilik tidak ada */
    public function resolve(string $type, int $ownerId): ?array
    {
        return isset($this->resolvers[$type]) ? ($this->resolvers[$type])($ownerId) : null;
    }

    public function has(string $type): bool
    {
        return isset($this->types[$type]);
    }
}
