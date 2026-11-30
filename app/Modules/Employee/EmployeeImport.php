<?php

namespace App\Modules\Employee;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Organization\Models\OrgUnit;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pembaca dan pemeriksa berkas impor employee (EMP-003): JSON (daftar objek) atau CSV, dibaca di memori (maksimal 1 MB dan 500 baris),
 * kolom: full_name, nik, birth_date, join_date, unit_code, position_code (+ birth_place, gender, phone, personal_email opsional).
 * Setiap baris diperiksa sama seperti pembuatan manual; duplikat NIK (di basis data dan di dalam berkas) dan galat per baris ditolak dengan alasan.
 */
class EmployeeImport
{
    public const MAX_BYTES = 1048576;

    public const MAX_ROWS = 500;

    public const REQUIRED = ['full_name', 'nik', 'join_date', 'unit_code', 'position_code'];

    public const OPTIONAL = ['birth_date', 'birth_place', 'gender', 'phone', 'personal_email'];

    public function __construct(private readonly EmployeeRules $rules, private readonly SensitiveData $sensitive, private readonly AccessEvaluator $evaluator) {}

    /** @return list<array<string, mixed>> */
    public function parse(string $content, string $format): array
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => __('emp::emp.errors.import_too_large')]);
        }

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $rows = $format === 'csv' ? $this->csv($content) : $this->json($content);

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('emp::emp.errors.import_empty')]);
        }

        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => __('emp::emp.errors.import_too_many', ['max' => self::MAX_ROWS])]);
        }

        return $rows;
    }

    /**
     * Memeriksa satu baris tanpa menulis apa pun.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, true>  $seenNik
     * @return array{line: int, name: string, nik_masked: ?string, unit_id: ?int, position_id: ?int, data: array<string, mixed>, errors: list<string>}
     */
    public function evaluate(User $actor, array $row, int $line, array &$seenNik): array
    {
        $out = ['line' => $line, 'name' => (string) ($row['full_name'] ?? ''), 'nik_masked' => null, 'unit_id' => null, 'position_id' => null, 'data' => [], 'errors' => []];

        foreach (self::REQUIRED as $required) {
            if (trim((string) ($row[$required] ?? '')) === '') {
                $out['errors'][] = __('emp::emp.errors.import_required', ['field' => $required]);
            }
        }

        $input = array_intersect_key($row, array_flip(['full_name', 'nik', 'join_date', ...self::OPTIONAL]));

        try {
            $out['data'] = $this->rules->normalize($input);
        } catch (ValidationException $e) {
            array_push($out['errors'], ...collect($e->errors())->flatten()->all());
        }

        $nik = $out['data']['nik'] ?? null;

        if ($nik !== null) {
            $out['nik_masked'] = $this->sensitive->maskNik($nik);

            if (isset($seenNik[$nik])) {
                $out['errors'][] = __('emp::emp.errors.import_duplicate_file');
            }
            $seenNik[$nik] = true;

            if (Employee::query()->where('nik_hash', $this->sensitive->blindIndex($nik))->exists()) {
                $out['errors'][] = __('emp::emp.errors.nik_duplicate');
            }
        }

        $unit = OrgUnit::query()->where('code', strtoupper(trim((string) ($row['unit_code'] ?? ''))))->first();
        $position = OrgPosition::query()->where('code', strtoupper(trim((string) ($row['position_code'] ?? ''))))->first();

        if ($unit === null || $position === null) {
            $out['errors'][] = __('emp::emp.errors.import_codes');

            return $out;
        }

        $out['unit_id'] = $unit->id;
        $out['position_id'] = $position->id;

        try {
            $this->rules->assertEmployment($unit->id, $position->id, $this->date($out['data']['join_date'] ?? null));
        } catch (ValidationException $e) {
            array_push($out['errors'], ...collect($e->errors())->flatten()->all());
        }

        if (! $this->evaluator->simulate($actor, 'EMP.create', new SimulatedResource(['unit' => [$unit->id]], $actor->getKey(), 'draft'))->allowed) {
            $out['errors'][] = __('emp::emp.errors.import_scope');
        }

        return $out;
    }

    private function date(?string $date): Carbon
    {
        try {
            return Carbon::parse($date ?? BusinessDate::today())->startOfDay();
        } catch (Throwable) {
            return BusinessDate::now();
        }
    }

    /** @return list<array<string, mixed>> */
    private function json(string $content): array
    {
        $data = json_decode($content, true);

        if (! is_array($data) || ! array_is_list($data) || array_filter($data, fn ($r) => ! is_array($r)) !== []) {
            throw ValidationException::withMessages(['file' => __('emp::emp.errors.import_unreadable')]);
        }

        return $data;
    }

    /** @return list<array<string, mixed>> */
    private function csv(string $content): array
    {
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', $content), fn ($l) => trim($l) !== ''));
        $header = array_map(fn ($h) => strtolower(trim($h)), str_getcsv(array_shift($lines) ?? ''));

        if (array_diff(self::REQUIRED, $header) !== []) {
            throw ValidationException::withMessages(['file' => __('emp::emp.errors.import_columns', ['columns' => implode(', ', self::REQUIRED)])]);
        }

        return array_map(fn ($line) => array_combine($header, array_pad(array_slice(str_getcsv($line), 0, count($header)), count($header), '')), $lines);
    }
}
