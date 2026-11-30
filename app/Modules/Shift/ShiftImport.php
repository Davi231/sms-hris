<?php

namespace App\Modules\Shift;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftTemplate;
use App\Support\Export\Csv;
use Illuminate\Validation\ValidationException;

/**
 * FR-05: berkas CSV (kolom employee_number, work_date, template_code, note opsional; template_code "OFF" = libur). Karyawan tanpa penempatan dalam
 * akses pengimpor mendapat pesan yang sama dengan nomor yang tidak ada. TODO-DEC-02: format resmi client belum ada.
 */
class ShiftImport
{
    public const REQUIRED = ['employee_number', 'work_date', 'template_code'];

    public function __construct(private readonly ShiftScope $scope, private readonly ShiftRules $rules, private readonly ShiftAccess $access) {}

    /** @return list<array<string, string>> */
    public function parse(string $content): array
    {
        $rows = Csv::rows($content, self::REQUIRED);

        if (is_string($rows)) {
            throw ValidationException::withMessages(['file' => __('shf::shf.errors.import_'.$rows, ['columns' => implode(', ', self::REQUIRED), 'max' => Csv::MAX_ROWS])]);
        }

        return $rows;
    }

    /**
     * Memeriksa seluruh berkas tanpa menulis apa pun.
     *
     * @return list<array{line: int, number: string, name: ?string, date: string, code: string, errors: list<string>, candidate: ?ShiftEntry}>
     */
    public function evaluate(User $actor, string $content): array
    {
        $result = $candidates = $seen = [];

        foreach ($this->parse($content) as $index => $row) {
            $item = ['line' => $index + 2, 'number' => $row['employee_number'], 'name' => null, 'date' => $row['work_date'], 'code' => mb_strtoupper($row['template_code']), 'errors' => [], 'candidate' => null];

            try {
                $date = ShiftRules::date($row['work_date'], 'work_date');
                $employee = Employee::query()->where('employee_number', $row['employee_number'])->first();
                $placements = $employee === null ? collect() : $this->scope->placements($actor, ShiftAccess::IMPORT)->where('employee_id', $employee->id)->covering($date)->with('site')->get();

                if ($placements->count() !== 1) {
                    throw ValidationException::withMessages(['employee_number' => __($placements->isEmpty() ? 'shf::shf.errors.import_unknown' : 'shf::shf.errors.choose_placement')]);
                }

                $item['name'] = $employee->full_name;
                $key = $employee->id.':'.$date;

                if (isset($seen[$key])) {
                    throw ValidationException::withMessages(['work_date' => __('shf::shf.errors.import_duplicate', ['line' => $seen[$key]])]);
                }

                $seen[$key] = $item['line'];
                $existing = ShiftEntry::query()->where('employee_id', $employee->id)->whereDate('work_date', $date)->whereIn('state', ['draft', 'in_review', 'published'])->get();

                if ($existing->contains('state', 'in_review')) {
                    throw ValidationException::withMessages(['work_date' => __('shf::shf.errors.in_review')]);
                }

                if ($existing->contains(fn (ShiftEntry $e) => ! $this->access->allowsAny($actor, ShiftAccess::IMPORT, $e))) {
                    throw ValidationException::withMessages(['work_date' => __('shf::shf.errors.outside_scope')]);
                }

                $off = $item['code'] === 'OFF';
                $template = $off ? null : ShiftTemplate::query()->where('code', $item['code'])->first();
                $candidates[$index] = $this->rules->build($placements->first(), $date, $off ? 'off' : 'shift', $template, 'import', $row['note'] ?? null);
                $item['candidate'] = $candidates[$index];
            } catch (ValidationException $e) {
                $item['errors'] = collect($e->errors())->flatten()->values()->all();
            }

            $result[$index] = $item;
        }

        foreach ($this->rules->blocked($candidates) as $index => $errors) {
            $result[$index] = ['errors' => $errors, 'candidate' => null] + $result[$index];
        }

        return array_values($result);
    }
}
