<?php

namespace App\Modules\Approval\Actions;

use App\Models\User;
use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalDelegationGranted;
use App\Modules\Approval\Models\ApprovalDelegation;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * APR-004: delegasi atas nama SENDIRI (APR.delegate), terbatas pada jenis transaksi dan periode. Batas nominal
 * belum ditetapkan (TODO-DEC-04). Delegator tetap harus berhak saat keputusan diambil; delegate tidak bisa menyetujui
 * transaksinya sendiri (pemisahan tugas tetap berlaku).
 */
class CreateDelegation
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit, private readonly ApprovalTypes $types) {}

    /** @param list<string> $transactionTypes */
    public function handle(User $delegator, User $delegate, array $transactionTypes, string $from, string $to, ?string $reason, string $key): ?ApprovalDelegation
    {
        Gate::forUser($delegator)->authorize('APR.delegate');

        $result = null;

        $this->once($key, function () use ($delegator, $delegate, $transactionTypes, $from, $to, $reason, &$result) {
            if ($delegator->is($delegate) || ! $delegate->isActive()) {
                throw ValidationException::withMessages(['delegate' => __('apr::apr.errors.delegate_invalid')]);
            }

            $types = array_values(array_unique($transactionTypes));
            if ($types === [] || array_filter($types, fn ($t) => ! $this->types->has($t)) !== []) {
                throw ValidationException::withMessages(['transaction_types' => __('apr::apr.errors.delegation_types')]);
            }

            $start = Carbon::parse($from)->startOfDay();
            $end = Carbon::parse($to)->startOfDay();
            if ($end->lt($start) || $end->lt(BusinessDate::now())) {
                throw ValidationException::withMessages(['effective_to' => __('apr::apr.errors.delegation_window')]);
            }

            $delegation = ApprovalDelegation::create([
                'delegator_id' => $delegator->id, 'delegate_id' => $delegate->id, 'transaction_types' => $types,
                'effective_from' => $start->toDateString(), 'effective_to' => $end->toDateString(), 'status' => 'active', 'reason' => $reason ? mb_substr($reason, 0, 255) : null,
            ]);

            $this->audit->record('approval.delegation.created', actor: $delegator, object: $delegation, critical: true,
                metadata: ['delegate_id' => $delegate->id, 'types' => $types, 'from' => $start->toDateString(), 'to' => $end->toDateString()]);

            ApprovalDelegationGranted::dispatch($delegation);

            $result = $delegation;
        });

        return $result;
    }
}
