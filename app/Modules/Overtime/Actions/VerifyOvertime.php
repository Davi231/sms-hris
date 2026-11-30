<?php

namespace App\Modules\Overtime\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Verifikasi (EX-OVT: jam tanpa verifikasi tidak dibayar): pemegang OVT.review yang bukan pemiliknya, boleh orang yang sama dengan penyetuju
 * rencana (keputusan pemilik proyek 2026-11-29), tetapi pengisi jam manual tidak memverifikasi isiannya sendiri. Angka terverifikasi = yang dihitung dalam rencana, ditambah kelebihan hanya bila diberi
 * alasan; atau ditolak (0) dengan alasan.
 */
class VerifyOvertime
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, OvertimeRequest $request, string $decision, int $extraMinutes, ?string $note, string $idempotencyKey, ?string $expectedVersion = null): ?OvertimeRequest
    {
        Gate::forUser($actor)->authorize('OVT.review', $request);

        $result = null;

        $this->once('ovt.verify.'.$idempotencyKey, function () use ($actor, $request, $decision, $extraMinutes, $note, $expectedVersion, &$result) {
            $employee = Employee::query()->lockForUpdate()->find($request->employee_id);
            $row = OvertimeRequest::query()->lockForUpdate()->findOrFail($request->id);
            RecordVersion::assert($expectedVersion, $row);
            $note = trim((string) $note);

            if ($employee?->user_id === $actor->getKey()) {
                $this->fail('request', 'own');
            }

            if ($row->getAttribute('status') !== 'realized') {
                $this->fail('request', 'not_verifiable');
            }

            $declined = $decision === 'decline';

            if (! $declined && $row->typedManuallyBy($actor->getKey())) {
                $this->fail('request', 'verify_by_other');
            }

            if (! $declined && ($extraMinutes < 0 || $extraMinutes > (int) $row->excess_minutes)) {
                $this->fail('extra_minutes', 'extra', ['max' => (int) $row->excess_minutes]);
            }

            if (($declined || $extraMinutes > 0) && $note === '') {
                $this->fail('note', 'reason_required');
            }

            $minutes = $declined ? 0 : (int) $row->counted_minutes + $extraMinutes;

            if (! $declined && $minutes === 0) {
                $this->fail('extra_minutes', 'nothing_to_verify');
            }

            $row->fill(['status' => $declined ? 'declined' : 'verified', 'verified_minutes' => $minutes, 'verified_by' => $actor->getKey(), 'verified_at' => now(), 'verification_note' => $note === '' ? null : mb_substr($note, 0, 500)])->save();
            $this->audit->record($declined ? 'overtime.declined' : 'overtime.verified', actor: $actor, object: $row, critical: true,
                metadata: ['minutes' => $minutes, 'planned' => $row->planned_minutes, 'counted' => $row->counted_minutes, 'extra' => $declined ? 0 : $extraMinutes, 'note' => $note]);

            $result = $row->fresh();
        });

        return $result;
    }

    /** @param array<string, mixed> $params */
    private function fail(string $field, string $reason, array $params = []): never
    {
        throw ValidationException::withMessages([$field => __('ovt::ovt.errors.'.$reason, $params)]);
    }
}
