<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\AttendanceAccess;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** CFG-002 kebijakan absensi per site: versi baru bertanggal efektif (paling cepat hari ini di zona site), beralasan; versi lama dipertahankan. */
class SaveAttendancePolicy
{
    use Idempotent;

    public function __construct(private readonly ShiftAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, int $siteId, bool $selfieRequired, string $effectiveFrom, ?string $reason, string $idempotencyKey, ?string $expectedVersion = null): ?AttendancePolicy
    {
        $this->access->authorizeAny($actor, AttendanceAccess::CONFIGURE, $this->access->siteSubject($siteId));

        $result = null;

        $this->once('att.policy.'.$idempotencyKey, function () use ($actor, $siteId, $selfieRequired, $effectiveFrom, $reason, $expectedVersion, &$result) {
            $site = Site::query()->lockForUpdate()->findOrFail($siteId);
            $versions = AttendancePolicy::query()->where('site_id', $site->id)->orderBy('version')->get();
            RecordVersion::assert($expectedVersion, $versions);
            $reason = trim((string) $reason);
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveFrom) && Carbon::parse($effectiveFrom)->toDateString() === $effectiveFrom ? $effectiveFrom : null;
            $errors = [];

            if ($date === null || $date < $site->today()) {
                $errors['effective_from'] = __('att::att.errors.effective');
            }

            if ($reason === '') {
                $errors['reason'] = __('att::att.errors.reason_required');
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $result = AttendancePolicy::create(['site_id' => $site->id, 'version' => (int) $versions->max('version') + 1, 'selfie_required' => $selfieRequired,
                'effective_from' => $date, 'reason' => mb_substr($reason, 0, 500), 'created_by' => $actor->getKey()]);
            $this->audit->record('attendance.policy.saved', actor: $actor, object: $site, critical: true, version: $result->version,
                metadata: ['selfie_required' => $selfieRequired, 'effective_from' => $date, 'reason' => $reason]);
        });

        return $result;
    }
}
