<?php

namespace App\Modules\Audit;

use App\Models\User;
use App\Modules\Audit\Models\AuditDomain;
use App\Modules\Config\Parameters;
use App\Support\Audit\AuditEvents;
use App\Support\Audit\AuditLog;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use Illuminate\Database\Eloquent\Builder;

/**
 * Himpunan entri audit yang BOLEH dilihat seorang pengguna (PRD: "akses audit terbatas"):
 *  - entri biasa: AUD.view atau AUD.review; entri security log: AUD.security_log atau AUD.review;
 *  - dibatasi domain audit (scope resource/audit_domain; company = semua) per penugasan;
 *  - dibatasi rentang waktu (parameter aud.view_window_days).
 * Semua pembacaan (daftar, detail, ekspor) memakai kelas ini.
 */
class AuditQuery
{
    public function __construct(private readonly AccessEvaluator $evaluator, private readonly Parameters $parameters) {}

    /** @return Builder<AuditLog> */
    public function visible(User $user): Builder
    {
        $normal = $this->domainKeys($user, ['AUD.view', 'AUD.review']);
        $security = $this->domainKeys($user, ['AUD.security_log', 'AUD.review']);
        $query = AuditLog::query();

        if ($normal === [] && $security === []) {
            return $query->whereRaw('1 = 0');
        }

        $window = (int) $this->parameters->get('aud.view_window_days'); // TODO-DEC-08
        if ($window > 0) {
            $query->where('occurred_at', '>=', now()->subDays($window));
        }

        return $query->where(function (Builder $w) use ($normal, $security) {
            if ($normal !== []) {
                $w->orWhere(fn (Builder $n) => $this->inDomains($n->where(fn ($x) => $this->notSecurity($x)), $normal));
            }

            if ($security !== []) {
                $w->orWhere(fn (Builder $s) => $this->inDomains($s->where(fn ($x) => $this->security($x)), $security));
            }
        });
    }

    /**
     * @param  array<string, mixed>  $filters  search, result, from, to, domain, critical
     * @param  Builder<AuditLog>  $query
     * @return Builder<AuditLog>
     */
    public function filter(Builder $query, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return $query
            ->when($search !== '', fn (Builder $q) => $q->where(function (Builder $w) use ($search) {
                $w->where('action', 'like', "%{$search}%")->orWhere('object_id', $search)->orWhere('object_type', 'like', "%{$search}%")
                    ->orWhereIn('actor_id', User::query()->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")->select('id'));
            }))
            ->when(filled($filters['result'] ?? null), fn (Builder $q) => $q->where('result', $filters['result']))
            ->when(filled($filters['from'] ?? null), fn (Builder $q) => $q->where('occurred_at', '>=', $filters['from'].' 00:00:00'))
            ->when(filled($filters['to'] ?? null), fn (Builder $q) => $q->where('occurred_at', '<=', $filters['to'].' 23:59:59'))
            ->when(filled($filters['domain'] ?? null), fn (Builder $q) => $q->where('action', 'like', $filters['domain'].'.%'))
            ->when(($filters['critical'] ?? null) === '1', fn (Builder $q) => $q->where('critical', true));
    }

    /** @return list<string> domain yang tampil untuk filter (sesuai scope pengguna) */
    public function domainChoices(User $user): array
    {
        return array_values(array_unique(array_merge(
            $this->domainKeys($user, ['AUD.view', 'AUD.review']),
            $this->domainKeys($user, ['AUD.security_log', 'AUD.review']),
        )));
    }

    /**
     * Domain yang boleh dibaca lewat salah satu permission. Tiap penugasan dinilai sendiri (company = semua domain,
     * resource/audit_domain = domain itu); scope jenis lain tidak berlaku untuk log.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function domainKeys(User $user, array $permissions): array
    {
        $keys = [];

        foreach ($permissions as $permission) {
            foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
                foreach ($grant->scopes as $scope) {
                    if ($scope['type'] === ScopeType::Company) {
                        return AuditEvents::domains();
                    }

                    if ($scope['type'] === ScopeType::Resource && $scope['resource_type'] === 'audit_domain' && $scope['ref'] !== null) {
                        $key = AuditDomain::query()->whereKey($scope['ref'])->value('key');
                        $key && $keys[] = $key;
                    }
                }
            }
        }

        return array_values(array_unique($keys));
    }

    /** @param Builder<AuditLog> $query */
    private function inDomains(Builder $query, array $keys): Builder
    {
        return $query->where(function (Builder $w) use ($keys) {
            foreach ($keys as $key) {
                $w->orWhere('action', 'like', $key.'.%');
            }
        });
    }

    private function security(Builder $query): Builder
    {
        foreach (AuditEvents::SECURITY_PREFIXES as $prefix) {
            $query->orWhere('action', 'like', $prefix.'%');
        }

        return $query;
    }

    private function notSecurity(Builder $query): Builder
    {
        foreach (AuditEvents::SECURITY_PREFIXES as $prefix) {
            $query->where('action', 'not like', $prefix.'%');
        }

        return $query;
    }
}
