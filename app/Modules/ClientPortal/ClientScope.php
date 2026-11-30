<?php

namespace App\Modules\ClientPortal;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Project\Models\Project;
use App\Support\Scope\ScopeRefs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * BR-CPT: portal klien hanya mengenali scope proyek dan site. Scope perusahaan, unit, atau wilayah TIDAK membuka apa pun di portal ini, agar
 * salah konfigurasi tidak memperlihatkan proyek klien lain. Semua daftar, ringkasan, dan ekspor lewat penyaring yang sama (UAT-CPT).
 */
class ClientScope
{
    public function __construct(private readonly ScopeRefs $refs) {}

    public static function fail(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => __('cpt::cpt.errors.'.$key)]);
    }

    /** @return array{project: list<int>, site: list<int>} */
    public function refs(User $user): array
    {
        $refs = $this->refs->for($user, 'CPT.view');

        return ['project' => $refs['project'] ?? [], 'site' => $refs['site'] ?? []];
    }

    /** Proyek yang terlihat: yang diberikan langsung, atau yang punya penempatan di site yang diberikan. @return Collection<int, Project> */
    public function projects(User $user): Collection
    {
        $refs = $this->refs($user);

        return Project::query()->where(fn ($q) => $q->whereIn('id', $refs['project'])->orWhereIn('id', Assignment::query()->whereNull('cancelled_at')->whereIn('site_id', $refs['site'])->select('project_id')))
            ->whereNotIn('status', ['draft'])->orderBy('code')->get();
    }

    /** Batasi kueri berkolom project_id dan site_id pada satu proyek yang terlihat. */
    public function limit(Builder $query, User $user, int $projectId, ?int $siteId = null): Builder
    {
        $refs = $this->refs($user);
        $table = $query->getModel()->getTable();

        return $query->where("{$table}.project_id", $projectId)
            ->when($siteId, fn ($q, $id) => $q->where("{$table}.site_id", $id))
            ->when(! in_array($projectId, $refs['project'], true), fn ($q) => $q->whereIn("{$table}.site_id", $refs['site']));
    }

    /** @return list<int>|null site yang boleh dilihat pada proyek itu; null = semua site proyek */
    public function sites(User $user, int $projectId): ?array
    {
        $refs = $this->refs($user);

        return in_array($projectId, $refs['project'], true) ? null : $refs['site'];
    }
}
