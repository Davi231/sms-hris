<?php

namespace App\Modules\Approval;

use App\Modules\Approval\Models\ApprovalWorkflow;
use Carbon\CarbonInterface;

/** Memilih workflow aktif dan efektif untuk jenis transaksi + scope; yang paling spesifik menang, lalu versi tertinggi. */
class WorkflowResolver
{
    private const SPECIFICITY = ['resource' => 6, 'site' => 5, 'project' => 4, 'unit' => 3, 'region' => 2, 'company' => 1];

    /** @param array<string, mixed> $attributes atribut scope transaksi (lihat ScopedResource) */
    public function resolve(string $type, array $attributes, CarbonInterface $on): ?ApprovalWorkflow
    {
        $candidates = ApprovalWorkflow::query()->with('steps')->where('transaction_type', $type)->where('status', 'active')->effectiveOn($on)->get();

        return $candidates->filter(fn (ApprovalWorkflow $w) => $this->matches($w, $attributes))
            ->sortByDesc(fn (ApprovalWorkflow $w) => [self::SPECIFICITY[$w->scope_type] ?? 0, $w->version])
            ->first();
    }

    private function matches(ApprovalWorkflow $workflow, array $attributes): bool
    {
        return match ($workflow->scope_type) {
            'company' => true,
            'resource' => $this->contains($attributes['resource'][$workflow->resource_type] ?? null, $workflow->scope_ref),
            default => $this->contains($attributes[$workflow->scope_type] ?? null, $workflow->scope_ref),
        };
    }

    private function contains(mixed $attribute, ?int $ref): bool
    {
        return $attribute !== null && $ref !== null && in_array($ref, array_map('intval', (array) $attribute), true);
    }
}
