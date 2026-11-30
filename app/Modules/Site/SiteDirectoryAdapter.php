<?php

namespace App\Modules\Site;

use App\Models\User;
use App\Modules\Project\Contracts\SiteDirectory;
use App\Modules\Site\Models\Site;
use Carbon\CarbonInterface;

/** Direktori site untuk PRO. Hanya site Active yang dapat ditautkan; draf dan nonaktif tetap punya nama (histori terbaca). */
class SiteDirectoryAdapter implements SiteDirectory
{
    public function __construct(private readonly SiteScope $scope) {}

    public function exists(int $siteId): bool
    {
        return Site::query()->whereKey($siteId)->exists();
    }

    public function isActive(int $siteId, CarbonInterface $on): bool
    {
        return Site::query()->whereKey($siteId)->where('status', 'active')->exists();
    }

    public function name(int $siteId): ?string
    {
        return Site::query()->whereKey($siteId)->value('name');
    }

    public function names(array $siteIds): array
    {
        return Site::query()->whereIn('id', $siteIds)->orderBy('name')->pluck('name', 'id')->all();
    }

    public function canLink(User $actor, int $siteId): bool
    {
        return $this->scope->linkable(Site::query(), $actor)->whereKey($siteId)->exists();
    }

    public function options(CarbonInterface $on, User $actor): array
    {
        return $this->scope->linkable(Site::query()->where('status', 'active'), $actor)->orderBy('name')->pluck('name', 'id')->all();
    }
}
