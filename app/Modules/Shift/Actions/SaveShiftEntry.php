<?php

namespace App\Modules\Shift\Actions;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftTemplate;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftRules;
use App\Modules\Shift\ShiftScope;
use App\Modules\Shift\ShiftStore;
use App\Modules\Site\Models\Site;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * SHF-002: menyusun jadwal satu orang pada satu tanggal sebagai DRAF (karyawan belum melihatnya). Mengubah yang sudah terbit = versi baru;
 * `none` menarik jadwal terbit. Tanggal yang sudah lewat boleh disusun, tetapi terbitnya lewat persetujuan.
 */
class SaveShiftEntry
{
    use Idempotent;

    public function __construct(private readonly ShiftAccess $access, private readonly ShiftScope $scope, private readonly ShiftRules $rules, private readonly ShiftStore $store) {}

    /** @param array{employee_id?: int, assignment_id?: ?int, work_date?: string, kind?: string, template_id?: ?int, note?: ?string} $data */
    public function handle(User $actor, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?ShiftEntry
    {
        $employeeId = (int) ($data['employee_id'] ?? 0);
        $date = ShiftRules::date($data['work_date'] ?? null, 'work_date');
        $placement = $this->placement($actor, $employeeId, (int) ($data['assignment_id'] ?? 0), $date);

        $result = null;

        $this->once('shf.entry.'.$idempotencyKey, function () use ($actor, $employeeId, $date, $placement, $data, $expectedVersion, &$result) {
            Employee::query()->lockForUpdate()->find($employeeId);
            Site::query()->lockForUpdate()->find($placement->site_id);
            $slot = $this->store->slot($employeeId, $date);
            RecordVersion::assert($expectedVersion, $slot);

            // Menimpa jadwal yang ada butuh hak atas jadwal itu juga.
            foreach ($slot->whereIn('state', [...ShiftEntry::OPEN, 'published']) as $existing) {
                $this->access->authorizeAny($actor, ShiftAccess::WRITE, $existing);
            }

            if ($slot->contains('state', 'in_review')) {
                throw ValidationException::withMessages(['work_date' => __('shf::shf.errors.in_review')]);
            }

            $kind = (string) ($data['kind'] ?? 'shift');
            $live = $slot->firstWhere('state', 'published');

            if ($kind === 'none' && ($live === null || $live->kind === 'none')) {
                throw ValidationException::withMessages(['kind' => __('shf::shf.errors.nothing_to_withdraw')]);
            }

            $target = $kind === 'none' ? $live->assignment : $placement;
            $template = $kind === 'shift' ? ShiftTemplate::query()->find((int) ($data['template_id'] ?? 0)) : null;
            $candidate = $this->rules->build($target, $date, $kind, $template, 'individual', $data['note'] ?? null);

            if (($errors = $this->rules->errors($candidate)) !== []) {
                throw ValidationException::withMessages($errors);
            }

            $result = $this->store->draft($actor, $candidate, $slot);
        });

        return $result;
    }

    /** Penempatan yang dipakai; bila tidak disebut, satu-satunya penempatan pada tanggal itu dalam scope pelaku. */
    private function placement(User $actor, int $employeeId, int $assignmentId, string $date): Assignment
    {
        if ($assignmentId > 0) {
            $placement = Assignment::query()->where('employee_id', $employeeId)->findOrFail($assignmentId);
            $this->access->authorizeAny($actor, ShiftAccess::WRITE, $placement);

            return $placement;
        }

        $found = $this->scope->placements($actor, ShiftAccess::WRITE)->where('employee_id', $employeeId)->covering($date)->get();

        if ($found->count() === 1) {
            return $found->first();
        }

        // Tanpa izin tulis sama sekali: 403.
        if (! collect(ShiftAccess::WRITE)->contains(fn (string $p) => Gate::forUser($actor)->allows($p))) {
            Gate::forUser($actor)->authorize(ShiftAccess::WRITE[0]);
        }

        throw ValidationException::withMessages(['assignment_id' => __($found->isEmpty() ? 'shf::shf.errors.no_placement_found' : 'shf::shf.errors.choose_placement')]);
    }
}
