<?php

namespace App\Modules\Offboarding;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Assignment\Models\AssignmentChange;
use App\Modules\Auth\Actions\DeactivateUser;
use App\Modules\Employee\Models\Employee;
use App\Modules\Offboarding\Models\OffboardingCase;
use App\Support\Audit\AuditLogger;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\DB;

/**
 * BR-OFF: sesudah hari kerja terakhir lewat, penempatan diakhiri pada tanggal itu, karyawan dinonaktifkan, dan akun dimatikan (sesi, remember
 * token, token API dicabut). Tidak ada yang dihapus. Akses akun ke slip lama ikut tertutup sampai SOP diputuskan (TODO-DEC-08).
 */
class AccessRevocation
{
    public function __construct(private readonly OffboardingChecklist $checklist, private readonly DeactivateUser $accounts, private readonly AuditLogger $audit) {}

    public function due(OffboardingCase $case): bool
    {
        return in_array($case->getAttribute('status'), OffboardingCase::RUNNING, true) && $case->access_revoked_at === null && $case->effective_date->toDateString() < BusinessDate::today();
    }

    public function apply(OffboardingCase $case, ?int $actorId = null): bool
    {
        return DB::transaction(function () use ($case, $actorId) {
            $row = OffboardingCase::query()->lockForUpdate()->findOrFail($case->id);

            if (! $this->due($row)) {
                return false;
            }

            $date = $row->effective_date->toDateString();
            $employee = Employee::query()->lockForUpdate()->findOrFail($row->employee_id);
            $actor = $actorId ?? $row->approved_by;
            $note = 'Offboarding '.$row->number();

            foreach (Assignment::query()->where('employee_id', $employee->id)->whereNull('cancelled_at')->whereDate('end_date', '>', $date)->lockForUpdate()->get() as $assignment) {
                $before = $assignment->end_date->toDateString();
                $cancel = $assignment->start_date->toDateString() > $date;
                $assignment->forceFill($cancel ? ['cancelled_at' => now(), 'cancel_reason' => $note] : ['end_date' => $date])->save();
                AssignmentChange::create(['assignment_id' => $assignment->id, 'kind' => $cancel ? 'cancelled' : 'ended', 'summary' => ['end_date' => ['before' => $before, 'after' => $cancel ? $before : $date]], 'reason' => $note, 'actor_id' => $actor]);
            }

            if ($employee->status !== 'inactive') {
                $employee->update(['status' => 'inactive', 'deactivated_at' => now(), 'deactivation_reason' => $note]);
                $this->audit->record('employee.deactivated', actor: $actor, object: $employee, critical: true, metadata: ['number' => $employee->employee_number, 'source' => $note]);
            }

            $user = $employee->user_id ? User::query()->lockForUpdate()->find($employee->user_id) : null;

            if ($user?->isActive()) {
                $this->accounts->revoke($user, $note, $actor);
            }

            $row->update(['access_revoked_at' => now()]);
            $this->audit->record('offboarding.access.revoked', actor: $actor, object: $row, critical: true, metadata: ['employee' => $employee->id, 'effective_date' => $date]);
            $this->checklist->sync($row);

            return true;
        });
    }

    /** Jalankan semua yang jatuh tempo (perintah harian). */
    public function runDue(): int
    {
        return OffboardingCase::query()->whereIn('status', OffboardingCase::RUNNING)->whereNull('access_revoked_at')->whereDate('effective_date', '<', BusinessDate::today())->get()
            ->filter(fn (OffboardingCase $case) => $this->apply($case))->count();
    }
}
