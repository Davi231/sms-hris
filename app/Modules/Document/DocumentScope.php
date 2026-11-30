<?php

namespace App\Modules\Document;

use App\Models\User;
use App\Modules\Document\Models\Document;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membatasi DAFTAR dokumen pada scope milik penugasan yang memberi permission itu (tiap penugasan membawa scopenya sendiri).
 * Scope yang belum bisa diterjemahkan ke kueri (subordinates, resource) tidak menghasilkan baris: default deny. Pemeriksaan
 * per objek (AccessEvaluator) tetap menjadi penentu akhir untuk unduhan.
 */
class DocumentScope
{
    public function __construct(private readonly AccessEvaluator $evaluator) {}

    /** @param Builder<Document> $query */
    public function apply(Builder $query, User $user, string $permission): Builder
    {
        $conditions = [];

        foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
            foreach ($grant->scopes as $scope) {
                $type = $scope['type'];

                if ($type === ScopeType::Company) {
                    return $query;
                }

                $column = match ($type) {
                    ScopeType::Unit => 'unit_id', ScopeType::Region => 'region_id', ScopeType::Project => 'project_id', ScopeType::Site => 'site_id',
                    ScopeType::Own => 'owner_user_id', default => null,
                };

                if ($column !== null) {
                    $conditions[] = [$column, $type === ScopeType::Own ? $user->getKey() : $scope['ref']];
                }
            }
        }

        if ($conditions === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($conditions) {
            foreach ($conditions as [$column, $value]) {
                $q->orWhere($column, $value);
            }
        });
    }
}
