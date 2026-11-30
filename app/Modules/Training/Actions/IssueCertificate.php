<?php

namespace App\Modules\Training\Actions;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Training\Models\Certificate;
use App\Modules\Training\Models\Course;
use App\Modules\Training\Models\Participant;
use App\Modules\Training\TrainingRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** TRN-004: terbitkan atau perpanjang sertifikat; yang lama tetap tersimpan sebagai riwayat. */
class IssueCertificate
{
    use Idempotent;

    public function __construct(private readonly EmployeeRecordScope $scope, private readonly TrainingRules $rules, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  employee_number, course_id, number, issued_on, expires_on, file */
    public function handle(User $actor, array $data, string $idempotencyKey): ?Certificate
    {
        Gate::forUser($actor)->authorize('TRN.manage');
        $employee = Employee::query()->where('employee_number', strtoupper(trim((string) ($data['employee_number'] ?? ''))))->first();

        if ($employee === null || ! Gate::forUser($actor)->allows('TRN.manage', $this->scope->subject($employee))) {
            TrainingRules::fail('employee_number', 'unknown', ['numbers' => (string) ($data['employee_number'] ?? '')]);
        }

        $course = Course::query()->find((int) ($data['course_id'] ?? 0)) ?? TrainingRules::fail('course_id', 'course');
        $number = trim((string) ($data['number'] ?? ''));
        $issued = TrainingRules::date($data['issued_on'] ?? null, 'issued_on');
        $expires = trim((string) ($data['expires_on'] ?? ''));
        // Masa berlaku sesuai dokumen; kosong memakai masa berlaku bawaan pelatihan bila ada.
        $expires = $expires !== '' ? TrainingRules::date($expires, 'expires_on') : ($course->valid_months ? Carbon::parse($issued)->addMonthsNoOverflow($course->valid_months)->toDateString() : null);

        if ($number === '' || mb_strlen($number) > 80) {
            TrainingRules::fail('number', 'number');
        }

        if ($issued > BusinessDate::today() || ($expires !== null && $expires < $issued)) {
            TrainingRules::fail('expires_on', 'period');
        }

        if (($data['file'] ?? null) === null) {
            TrainingRules::fail('file', 'file');
        }

        $result = null;
        $stored = null;

        try {
            $this->once('trn.cert.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $employee, $course, $number, $issued, $expires, $data, &$result, &$stored) {
                Employee::query()->lockForUpdate()->find($employee->id);

                if (Certificate::query()->where('employee_id', $employee->id)->where('course_id', $course->id)->where('number', $number)->exists()) {
                    TrainingRules::fail('number', 'number_taken');
                }

                $previous = Certificate::query()->current()->where('employee_id', $employee->id)->where('course_id', $course->id)->latest('id')->first();

                if ($previous && $issued < $previous->issued_on->toDateString()) {
                    TrainingRules::fail('issued_on', 'older');
                }

                $participant = Participant::query()->where('employee_id', $employee->id)->where('status', 'completed')->whereHas('session', fn ($q) => $q->where('course_id', $course->id))->latest('id')->first();
                $stored = $this->rules->store($data['file'], 'file');
                $result = Certificate::create(['employee_id' => $employee->id, 'course_id' => $course->id, 'participant_id' => $participant?->id, 'number' => $number, 'issued_on' => $issued, 'expires_on' => $expires,
                    'file_path' => $stored['path'], 'file_name' => $stored['name'], 'file_mime' => $stored['mime'], 'previous_id' => $previous?->id, 'issued_by' => $actor->getKey()]);
                $this->audit->record('training.certificate.issued', actor: $actor, object: $result, critical: true, metadata: ['course' => $course->code, 'renewal_of' => $previous?->id]);
            });
        } catch (Throwable $e) {
            if ($stored) {
                Storage::disk('training')->delete($stored['path']);
            }

            throw $e;
        }

        return $result;
    }
}
