<?php

namespace App\Modules\Training\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Notification\Notifier;
use App\Modules\Training\Models\Participant;
use App\Modules\Training\Models\Session;
use App\Modules\Training\TrainingRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\EmployeeRecordScope;
use Illuminate\Support\Facades\Gate;

/** TRN-002: tugaskan peserta dalam jangkauan. Yang sudah terdaftar dilewati. */
class AssignParticipants
{
    use Idempotent;

    public function __construct(private readonly EmployeeRecordScope $scope, private readonly Notifier $notifier, private readonly AuditLogger $audit) {}

    /** @param string $numbers nomor karyawan dipisah koma, spasi, atau baris @return int|null jumlah peserta baru */
    public function handle(User $actor, Session $session, string $numbers, string $idempotencyKey): ?int
    {
        Gate::forUser($actor)->authorize('TRN.manage');
        $list = array_values(array_unique(array_filter(array_map(fn ($n) => strtoupper(trim($n)), preg_split('/[\s,;]+/', $numbers) ?: []))));

        if ($list === [] || count($list) > 200) {
            TrainingRules::fail('employee_numbers', 'numbers');
        }

        $employees = Employee::query()->whereIn('employee_number', $list)->where('status', '!=', 'inactive')->get();
        $outside = $employees->reject(fn (Employee $e) => Gate::forUser($actor)->allows('TRN.manage', $this->scope->subject($e)));

        // Nomor tidak dikenal dan di luar scope dilaporkan sama, agar keberadaan karyawan lain tidak bocor.
        $missing = array_diff($list, $employees->diff($outside)->pluck('employee_number')->all());

        if ($missing !== []) {
            TrainingRules::fail('employee_numbers', 'unknown', ['numbers' => implode(', ', $missing)]);
        }

        $result = null;

        $this->once('trn.assign.'.$session->id.'.'.$idempotencyKey, function () use ($actor, $session, $employees, &$result) {
            $added = 0;

            foreach ($employees as $employee) {
                $participant = Participant::firstOrCreate(['session_id' => $session->id, 'employee_id' => $employee->id]);

                if ($participant->wasRecentlyCreated) {
                    $added++;

                    if ($employee->user_id) {
                        $this->notifier->notify('trn.training.assigned', [$employee->user_id], ['request' => $session->course->code], ['route' => 'trn.mine'], 'trn.assigned.'.$participant->id);
                    }
                }
            }

            $this->audit->record('training.participants.assigned', actor: $actor, object: $session, metadata: ['added' => $added]);
            $result = $added;
        });

        return $result;
    }
}
