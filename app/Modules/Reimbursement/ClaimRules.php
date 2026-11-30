<?php

namespace App\Modules\Reimbursement;

use App\Modules\Reimbursement\Models\ClaimCategory;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use Illuminate\Validation\ValidationException;

class ClaimRules
{
    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('rei::rei.errors.'.$key, $replace)]);
    }

    /** REI-002: penanda, bukan penolakan otomatis; penyetuju memutuskan atau mengembalikan klaim. @return list<string> */
    public function flags(ReimbursementClaim $claim, ClaimCategory $category): array
    {
        $others = fn () => ReimbursementClaim::query()->whereKeyNot($claim->id)->whereNotIn('status', ['rejected', 'cancelled']);
        $flags = [];

        if ($others()->where('evidence_sha256', $claim->evidence_sha256)->exists()) {
            $flags[] = 'duplicate_evidence';
        }

        if ($others()->where('employee_id', $claim->employee_id)->where('category_id', $claim->category_id)->where('amount', $claim->amount)->whereDate('expense_date', $claim->expense_date->toDateString())->exists()) {
            $flags[] = 'duplicate_claim';
        }

        $limit = $category->limitOn($claim->expense_date->toDateString());

        if ($limit !== null && $claim->amount > $limit) {
            $flags[] = 'over_limit';
        }

        return $flags;
    }
}
