<?php

namespace App\Support\Scope;

use App\Models\User;

/**
 * Membuang field yang tidak boleh dilihat user dari data keluaran (UI, API, ekspor; RBAC-003).
 * Field terlarang DIHAPUS dari hasil, bukan diisi null/nol.
 */
class FieldFilter
{
    public function __construct(private readonly AccessEvaluator $evaluator) {}

    /**
     * @param  array<string, mixed>  $record
     * @param  array<string, string>  $fieldMap  kunci keluaran => kunci field (mis. 'salary' => 'employee.salary')
     * @return array<string, mixed>
     */
    public function apply(User $user, array $record, array $fieldMap, string $permission, ?object $object = null, string $level = 'view'): array
    {
        foreach ($fieldMap as $outputKey => $field) {
            if (! $this->evaluator->simulate($user, $permission, $object, null, ['field' => $field, 'level' => $level])->allowed) {
                unset($record[$outputKey]);
            }
        }

        return $record;
    }
}
