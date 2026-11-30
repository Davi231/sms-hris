<?php

namespace App\Modules\Reimbursement\Actions;

use App\Models\User;
use App\Modules\Reimbursement\ClaimRules;
use App\Modules\Reimbursement\Models\ClaimCategory;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;

/** Kategori klaim dan batasnya (REI.configure). Batas baru berlaku sejak tanggal efektifnya; kosong = belum ditetapkan. */
class SaveClaimCategory
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, string $idempotencyKey, ?ClaimCategory $category = null, ?string $version = null): ?ClaimCategory
    {
        Gate::forUser($actor)->authorize('REI.configure', new SimulatedResource([]));
        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        $name = trim((string) ($data['name'] ?? ''));
        $limit = trim((string) ($data['limit_amount'] ?? ''));
        $status = (string) ($data['status'] ?? 'active');

        if ($category === null && ! preg_match('/^[A-Z0-9_-]{2,30}$/', $code)) {
            ClaimRules::fail('code', 'code');
        }

        if ($name === '' || mb_strlen($name) > 120 || ! in_array($status, ['active', 'inactive'], true)) {
            ClaimRules::fail('name', 'name');
        }

        if ($limit !== '' && (! ctype_digit($limit) || (int) $limit < 1 || strlen($limit) > 12)) {
            ClaimRules::fail('limit_amount', 'amount');
        }

        $from = trim((string) ($data['effective_from'] ?? '')) ?: BusinessDate::today();

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || strtotime($from) === false) {
            ClaimRules::fail('effective_from', 'effective');
        }

        $result = null;

        $this->once('rei.category.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $category, $version, $code, $name, $limit, $status, $from, &$result) {
            $values = ['name' => $name, 'status' => $status];
            $amount = $limit === '' ? null : (int) $limit;

            if ($category === null) {
                if (ClaimCategory::query()->where('code', $code)->exists()) {
                    ClaimRules::fail('code', 'code_taken');
                }

                $result = ClaimCategory::create($values + ['code' => $code]);
            } else {
                $locked = ClaimCategory::query()->lockForUpdate()->findOrFail($category->id);
                RecordVersion::assert((string) $version, $locked, $locked->limits()->get());
                $locked->update($values);
                $result = $locked;
            }

            if ($result->limitOn($from) !== $amount) {
                $result->limits()->create(['limit_amount' => $amount, 'effective_from' => $from, 'created_by' => $actor->getKey()]);
            }

            $this->audit->record('reimbursement.category.saved', actor: $actor, object: $result, critical: true, metadata: ['code' => $result->code, 'limit_amount' => $amount, 'effective_from' => $from] + $values);
        });

        return $result;
    }
}
