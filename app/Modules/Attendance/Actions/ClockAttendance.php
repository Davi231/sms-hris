<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\LocationCheck;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\PolicyReader;
use App\Modules\Attendance\PrivateFiles;
use App\Modules\Attendance\ShiftWindow;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ATT-001: clock in/out milik sendiri. Waktu selalu waktu server (isian waktu dari perangkat diabaikan). Tanpa lokasi tidak ada absensi
 * (UX-01). Kunci yang sama tidak menambah apa pun; baris employee dikunci agar dua permintaan bersamaan tidak membuat dua catatan.
 * Penolakan dicatat di audit tanpa koordinat.
 */
class ClockAttendance
{
    use Idempotent;

    public function __construct(
        private readonly ShiftWindow $windows, private readonly LocationCheck $location, private readonly PolicyReader $policies, private readonly PrivateFiles $files,
        private readonly Parameters $parameters, private readonly AuditLogger $audit,
    ) {}

    /** @param array{type?: string, latitude?: mixed, longitude?: mixed, accuracy?: mixed, photo?: mixed} $data @return AttendanceRecord|null null bila kunci sudah dipakai */
    public function handle(User $actor, array $data, string $idempotencyKey): ?AttendanceRecord
    {
        Gate::forUser($actor)->authorize('ATT.submit', new SimulatedResource(['owner_user_id' => $actor->getKey()]));

        $type = ($data['type'] ?? '') === 'out' ? 'out' : 'in';
        $result = null;
        $stored = null;

        try {
            $this->once('att.clock.'.$idempotencyKey, function () use ($actor, $data, $type, &$result, &$stored) {
                $employee = Employee::query()->where('user_id', $actor->getKey())->lockForUpdate()->first();

                if ($employee === null || $employee->status !== 'active') {
                    $this->fail('type', 'no_employee');
                }

                $at = $this->location->read($data) ?? $this->fail('location', 'location_required');

                if ($type === 'in') {
                    ['shift' => $shift, 'reason' => $reason, 'params' => $params] = $this->windows->forClockIn($employee);
                    $shift ?? $this->fail('type', $reason, $params);
                    $record = new AttendanceRecord([
                        'employee_id' => $employee->id, 'assignment_id' => $shift->assignment_id, 'project_id' => $shift->project_id, 'site_id' => $shift->site_id, 'work_date' => $shift->work_date,
                        'shift_entry_id' => $shift->id, 'shift_code' => $shift->shift_code, 'timezone' => $shift->timezone, 'scheduled_start' => $shift->starts_at, 'scheduled_end' => $shift->ends_at,
                        'break_minutes' => $shift->break_minutes, 'state' => 'open', 'exceptions' => [], 'source' => 'self',
                    ]);
                } else {
                    ['record' => $record, 'reason' => $reason] = $this->windows->forClockOut($employee);
                    $record ?? $this->fail('type', $reason);
                }

                $date = $record->work_date->toDateString();
                $check = $this->location->check($record->assignment, $date, $at);

                if (in_array('outside_radius', $check['exceptions'], true) && $this->parameters->get('att.outside_radius') === 'reject') { // TODO-DEC-02
                    $this->fail('location', 'outside_radius', ['distance' => $check['distance'] ?? '-']);
                }

                if ($this->policies->selfieRequired($record->site_id, $date)) {
                    $photo = $data['photo'] ?? null;
                    $stored = $photo === null ? $this->fail('photo', 'photo_required') : $this->files->image($photo, 'selfies', 'photo');
                }

                $now = now();
                $exceptions = array_values(array_unique([...($record->exceptions ?? []), ...$check['exceptions']]));
                $record->fill(($type === 'in' ? ['clock_in_at' => $now] : ['clock_out_at' => $now, 'state' => 'complete']) + ['exceptions' => $exceptions, 'needs_review' => $exceptions !== []])->save();

                $record->events()->create([
                    'type' => $type, 'occurred_at' => $now, 'latitude' => $at['latitude'], 'longitude' => $at['longitude'], 'accuracy_m' => $at['accuracy'], 'distance_m' => $check['distance'],
                    'geofence_id' => $check['geofence_id'], 'radius_m' => $check['radius'], 'location_result' => $check['result'], 'photo_path' => $stored['path'] ?? null,
                    'photo_sha256' => $stored['sha256'] ?? null, 'source' => 'self', 'actor_id' => $actor->getKey(),
                ]);

                $this->audit->record('attendance.clocked', actor: $actor, object: $record,
                    metadata: ['type' => $type, 'date' => $date, 'location' => $check['result'], 'distance_m' => $check['distance'], 'exceptions' => $check['exceptions']]);

                $result = $record->fresh();
            });
        } catch (ValidationException $e) {
            $this->audit->record('attendance.refused', actor: $actor, result: 'denied', metadata: ['type' => $type, 'fields' => array_keys($e->errors())]);

            throw $e;
        } catch (Throwable $e) {
            $this->files->delete($stored['path'] ?? null);

            throw $e;
        }

        return $result;
    }

    /** @param array<string, mixed> $params */
    private function fail(string $field, string $reason, array $params = []): never
    {
        throw ValidationException::withMessages([$field => __('att::att.errors.'.$reason, $params)]);
    }
}
