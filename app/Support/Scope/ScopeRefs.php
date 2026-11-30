<?php

namespace App\Support\Scope;

use App\Models\User;

/** Acuan scope per izin untuk menyaring daftar dan agregasi (dasbor, laporan). Tiap izin dihitung sendiri: scope tidak digabung antar-aksi. */
class ScopeRefs
{
    public function __construct(private readonly AccessEvaluator $evaluator) {}

    /** null = seluruh perusahaan; tanpa izin = semua daftar kosong (default deny). @return array{project: list<int>, site: list<int>, region: list<int>, unit: list<int>}|null */
    public function for(User $user, string $permission): ?array
    {
        $refs = ['project' => [], 'site' => [], 'region' => [], 'unit' => []];

        foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
            foreach ($grant->scopes as $scope) {
                if ($scope['type'] === ScopeType::Company) {
                    return null;
                }

                if ($scope['ref'] !== null && array_key_exists($scope['type']->value, $refs)) {
                    $refs[$scope['type']->value][] = $scope['ref'];
                }
            }
        }

        return $refs;
    }
}
