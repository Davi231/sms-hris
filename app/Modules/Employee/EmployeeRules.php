<?php

namespace App\Modules\Employee;

use App\Modules\Employee\Models\Employee;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Organization\OrgGraph;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Aturan data employee, satu tempat: format, NIK unik (satu ID per orang), hubungan kerja sah menurut ORG, kelengkapan sebelum aktif. */
class EmployeeRules
{
    /** Kolom langsung yang bukan identitas: tidak butuh approval. */
    public const CONTACT_FIELDS = ['phone', 'personal_email', 'address', 'emergency_name', 'emergency_phone', 'emergency_relation'];

    public const IDENTITY_FIELDS = ['nik', 'full_name', 'birth_date', 'birth_place', 'gender'];

    public function __construct(private readonly SensitiveData $sensitive, private readonly OrgGraph $graph) {}

    /**
     * Memeriksa dan menormalkan nilai kolom yang diberikan (hanya kunci yang ada).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function normalize(array $data): array
    {
        $errors = [];
        $out = [];

        foreach ($data as $field => $value) {
            $value = is_string($value) ? trim($value) : $value;
            $empty = $value === null || $value === '';

            switch ($field) {
                case 'full_name':
                    $empty || mb_strlen($value) > 150 ? $errors['full_name'] = __('emp::emp.errors.full_name') : $out[$field] = $value;
                    break;
                case 'nik':
                    $digits = $empty ? '' : preg_replace('/\D+/', '', (string) $value);
                    $empty ? $out[$field] = null : (strlen($digits) === 16 ? $out[$field] = $digits : $errors['nik'] = __('emp::emp.errors.nik_format'));
                    break;
                case 'birth_date':
                case 'join_date':
                    if ($empty) {
                        $out[$field] = null;
                    } else {
                        try {
                            $d = Carbon::parse((string) $value)->startOfDay();
                            $d->isFuture() && $field === 'birth_date' ? $errors[$field] = __('emp::emp.errors.birth_date') : $out[$field] = $d->toDateString();
                        } catch (Throwable) {
                            $errors[$field] = __('emp::emp.errors.date');
                        }
                    }
                    break;
                case 'gender':
                    $empty || in_array($value, ['male', 'female'], true) ? $out[$field] = $empty ? null : $value : $errors['gender'] = __('emp::emp.errors.gender');
                    break;
                case 'phone':
                case 'emergency_phone':
                    $empty || preg_match('/^[0-9+\-\s()]{6,30}$/', $value) ? $out[$field] = $empty ? null : $value : $errors[$field] = __('emp::emp.errors.phone');
                    break;
                case 'personal_email':
                    $empty || (filter_var($value, FILTER_VALIDATE_EMAIL) && mb_strlen($value) <= 190) ? $out[$field] = $empty ? null : $value : $errors[$field] = __('emp::emp.errors.email');
                    break;
                case 'birth_place':
                case 'emergency_name':
                case 'emergency_relation':
                    $empty ? $out[$field] = null : (mb_strlen($value) <= 150 ? $out[$field] = $value : $errors[$field] = __('emp::emp.errors.too_long'));
                    break;
                case 'address':
                    $empty ? $out[$field] = null : (mb_strlen($value) <= 1000 ? $out[$field] = $value : $errors[$field] = __('emp::emp.errors.too_long'));
                    break;
                default:
                    $errors[$field] = __('emp::emp.errors.unknown_field');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /** NIK tidak boleh dipakai employee lain (termasuk yang nonaktif: satu ID per orang). */
    public function assertNikUnique(?string $nik, ?int $exceptId = null): void
    {
        if ($nik === null) {
            return;
        }

        $exists = Employee::query()->where('nik_hash', $this->sensitive->blindIndex($nik))->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->exists();

        if ($exists) {
            throw ValidationException::withMessages(['nik' => __('emp::emp.errors.nik_duplicate')]);
        }
    }

    /** Unit aktif pada tanggal itu, jabatan aktif dan milik unit itu (hubungan unit-jabatan dari ORG). */
    public function assertEmployment(int $unitId, int $positionId, CarbonInterface $from): void
    {
        $unit = $this->graph->unitVersionOn($unitId, $from);

        if ($unit === null || ! $unit->is_active) {
            throw ValidationException::withMessages(['unit_id' => __('emp::emp.errors.unit')]);
        }

        $position = OrgPosition::query()->find($positionId) ? $this->graph->positionVersionOn($positionId, $from) : null;

        if ($position === null || ! $position->is_active || $position->unit_id !== $unitId) {
            throw ValidationException::withMessages(['position_id' => __('emp::emp.errors.position')]);
        }
    }

    /** Kelengkapan sebelum Validated. @return list<string> nama field yang kurang */
    public function missingForValidation(Employee $employee): array
    {
        $missing = [];

        foreach (['full_name', 'nik_hash', 'birth_date', 'join_date'] as $field) {
            if (blank($employee->{$field})) {
                $missing[] = $field === 'nik_hash' ? 'nik' : $field;
            }
        }

        if ($employee->employments()->doesntExist()) {
            $missing[] = 'employment';
        }

        return $missing;
    }
}
