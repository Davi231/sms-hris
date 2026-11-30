<?php

namespace App\Modules\Shift;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftTemplate;
use App\Modules\Site\SiteGate;
use App\Support\Locale\DateText;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pembentukan dan pemeriksaan satu baris jadwal, dipakai saat menyimpan draf, menjadwalkan massal, mengimpor, menerbitkan, dan menyetujui koreksi.
 * TODO-DEC-02: satu shift per karyawan per tanggal kerja; jeda minimum antar shift; aturan istirahat dan kerja malam.
 */
class ShiftRules
{
    public function __construct(private readonly SiteGate $sites, private readonly Parameters $parameters) {}

    public static function date(mixed $value, string $field): string
    {
        $raw = is_string($value) ? $value : '';

        try {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) ? Carbon::createFromFormat('!Y-m-d', $raw) : null;
        } catch (Throwable) {
            $date = null;
        }

        if ($date === null || $date->toDateString() !== $raw) {
            throw ValidationException::withMessages([$field => __('shf::shf.errors.date')]);
        }

        return $raw;
    }

    public static function reason(?string $reason): string
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('shf::shf.errors.reason_required')]);
        }

        return mb_substr($reason, 0, 500);
    }

    /**
     * Memeriksa rencana massal sebagai satu kesatuan: yang melanggar dikeluarkan sekaligus, lalu sisanya diperiksa ulang sampai stabil.
     *
     * @param  array<array-key, ShiftEntry>  $planned
     * @return array<array-key, list<string>> kunci baris yang diblokir => alasan
     */
    public function blocked(array $planned): array
    {
        $blocked = [];

        do {
            $found = [];
            $remaining = collect($planned)->except(array_keys($blocked));

            foreach ($remaining as $key => $row) {
                if (($errors = $this->errors($row, null, $remaining->values())) !== []) {
                    $found[$key] = array_values($errors);
                }
            }

            $blocked += $found;
        } while ($found !== []);

        return $blocked;
    }

    /**
     * Baris jadwal (belum disimpan) dari penempatan, tanggal, dan template. Waktu disimpan UTC; jam template dibaca di zona site.
     *
     * @throws ValidationException bila isian tidak dapat dibentuk (jenis atau template)
     */
    public function build(Assignment $placement, string $date, string $kind, ?ShiftTemplate $template, string $source, ?string $note = null): ShiftEntry
    {
        if (! in_array($kind, ShiftEntry::KINDS, true)) {
            throw ValidationException::withMessages(['kind' => __('shf::shf.errors.kind')]);
        }

        $note = trim((string) $note);
        $row = new ShiftEntry([
            'employee_id' => $placement->employee_id, 'assignment_id' => $placement->id, 'project_id' => $placement->project_id, 'site_id' => $placement->site_id,
            'work_date' => $date, 'kind' => $kind, 'timezone' => $placement->site->timezone, 'source' => $source, 'state' => 'draft',
            'note' => $note === '' ? null : mb_substr($note, 0, 500), 'break_minutes' => 0,
            'template_version_id' => null, 'shift_code' => null, 'starts_at' => null, 'ends_at' => null, 'break_starts_at' => null,
        ]);

        if ($kind !== 'shift') {
            return $row;
        }

        $usable = $template !== null && $template->status === 'active' && ($template->site_id === null || $template->site_id === $placement->site_id);
        $version = $usable ? $template->versionOn($date) : null;

        if ($version === null) {
            throw ValidationException::withMessages(['template_id' => __('shf::shf.errors.template')]);
        }

        $at = fn (string $time, bool $nextDay) => Carbon::createFromFormat('!Y-m-d H:i', $date.' '.$time, $row->timezone)->addDays($nextDay ? 1 : 0)->utc();

        return $row->fill([
            'template_version_id' => $version->id, 'shift_code' => $template->code, 'break_minutes' => $version->break_minutes,
            'starts_at' => $at($version->start_time, false), 'ends_at' => $at($version->end_time, $version->crossesMidnight()),
            'break_starts_at' => $version->break_start === null ? null : $at($version->break_start, $version->break_start < $version->start_time),
        ]);
    }

    /**
     * Pelanggaran baris. Penarikan (`none`) selalu sah. Bentrok dihitung terhadap jadwal yang akan berlaku pada tanggal-tanggal sekitar:
     * $pending null = draf terbuka menimpa versi terbit (saat menyusun); koleksi = hanya baris itu yang akan terbit bersama.
     *
     * @param  Collection<int, ShiftEntry>|null  $pending
     * @param  Collection<int, ShiftEntry>|null  $planned  rencana massal atau impor yang akan menjadi draf (menimpa yang tersimpan)
     * @return array<string, string>
     */
    public function errors(ShiftEntry $row, ?Collection $pending = null, ?Collection $planned = null): array
    {
        if ($row->kind === 'none') {
            return [];
        }

        $errors = [];
        $date = $row->work_date->toDateString();
        $placement = Assignment::query()->find($row->assignment_id);

        if (Employee::query()->whereKey($row->employee_id)->value('status') !== 'active') {
            $errors['employee_id'] = __('shf::shf.errors.employee');
        }

        if ($placement === null || $placement->cancelled_at !== null || $placement->employee_id !== $row->employee_id || $placement->site_id !== $row->site_id
            || $placement->project_id !== $row->project_id || $placement->start_date->toDateString() > $date || $placement->end_date->toDateString() < $date) {
            $errors['assignment_id'] = __('shf::shf.errors.no_placement', ['date' => DateText::date($date)]);
        }

        try {
            $this->sites->assertCanReceiveSchedules($row->site_id, Carbon::parse($date));
        } catch (ValidationException $e) {
            $errors['site_id'] = collect($e->errors())->flatten()->first();
        }

        if ($row->kind === 'shift' && ($clash = $this->clash($row, $pending, $planned)) !== null) {
            $errors['template_id'] = $clash;
        }

        return $errors;
    }

    /** @param Collection<int, ShiftEntry>|null $pending @param Collection<int, ShiftEntry>|null $planned */
    private function clash(ShiftEntry $row, ?Collection $pending, ?Collection $planned): ?string
    {
        $date = $row->work_date->toDateString();
        $near = [Carbon::parse($date)->subDays(2)->toDateString(), Carbon::parse($date)->addDays(2)->toDateString()];
        $stored = ShiftEntry::query()->where('employee_id', $row->employee_id)->whereDate('work_date', '>=', $near[0])->whereDate('work_date', '<=', $near[1])
            ->whereIn('state', $pending === null ? ['draft', 'in_review', 'published'] : ['published'])->get();

        // Per tanggal berlaku satu baris: yang belum terbit menimpa yang terbit.
        $effective = $stored->sortBy(fn (ShiftEntry $e) => $e->state === 'published' ? 0 : 1)->keyBy(fn (ShiftEntry $e) => $e->work_date->toDateString());

        foreach (collect($pending)->merge($planned ?? []) as $other) {
            if ($other->employee_id === $row->employee_id) {
                $effective->put($other->work_date->toDateString(), $other);
            }
        }

        $rest = (int) $this->parameters->get('shf.min_rest_minutes'); // TODO-DEC-02
        $effective->forget($date);

        foreach ($effective as $day => $other) {
            if ($other->kind !== 'shift' || $day < $near[0] || $day > $near[1]) {
                continue;
            }

            if ($row->starts_at->lt($other->ends_at) && $other->starts_at->lt($row->ends_at)) {
                return __('shf::shf.errors.overlap', ['date' => DateText::date($day), 'code' => $other->shift_code]);
            }

            $gap = $row->starts_at->gte($other->ends_at) ? $other->ends_at->diffInMinutes($row->starts_at) : $row->ends_at->diffInMinutes($other->starts_at);

            if ($rest > 0 && $gap < $rest) {
                return __('shf::shf.errors.rest', ['date' => DateText::date($day), 'minutes' => $rest]);
            }
        }

        return null;
    }
}
