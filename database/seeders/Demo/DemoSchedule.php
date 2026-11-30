<?php

namespace Database\Seeders\Demo;

use App\Modules\Shift\Actions\PublishShifts;
use App\Modules\Shift\Actions\SaveShiftEntry;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftTemplate;
use Carbon\CarbonImmutable;

/** Pola jadwal contoh tiap karyawan demo, dipakai saat membuat dan saat memperpanjang jadwal. TODO-DEC-02: pola resmi belum ada. */
final class DemoSchedule
{
    /** kode => [nama, mulai, selesai, mulai istirahat] */
    public const TEMPLATES = [
        'DEMO-PAGI' => ['Shift Pagi (Demo)', '07:00', '15:00', '11:00'],
        'DEMO-SIANG' => ['Shift Siang (Demo)', '15:00', '23:00', '18:00'],
        'DEMO-MALAM' => ['Shift Malam (Demo)', '23:00', '07:00', '02:00'],
        // Mulai 01.00 agar jendela clock in (dibuka 60 menit sebelumnya) tidak pernah menyentuh hari sebelumnya.
        'DEMO-UJI' => ['Shift Uji Sehari Penuh (Demo)', '01:00', '23:59', '12:00'],
    ];

    public function __construct(private readonly DemoContext $demo) {}

    /** @return string|null kode template; null = libur */
    public function code(string $username, CarbonImmutable $date): ?string
    {
        $offset = (int) $this->demo->today->diffInDays($date, false);
        $day = $date->dayOfWeekIso; // 1 = Senin
        $today = $offset === 0;

        return match ($username) {
            'karyawan' => $offset >= 0 ? 'DEMO-UJI' : ($day === 7 ? null : 'DEMO-PAGI'),
            'karyawan2' => $day === 7 && ! $today ? null : 'DEMO-PAGI',
            'karyawan3' => $day === 6 && ! $today ? null : 'DEMO-SIANG',
            'karyawan4' => $day === 5 && ! $today ? null : 'DEMO-MALAM',
            'karyawan5' => $today || $day === 7 ? null : 'DEMO-PAGI',
            'karyawan6' => $day === 7 && ! in_array($offset, [0, 1], true) ? null : 'DEMO-PAGI',
            default => $day === 7 && ! $today ? null : 'DEMO-PAGI',
        };
    }

    /** Menyusun tanggal yang belum punya jadwal lalu menerbitkannya. */
    public function fill(CarbonImmutable $from, CarbonImmutable $to): void
    {
        $templates = ShiftTemplate::query()->whereIn('code', array_keys(self::TEMPLATES))->pluck('id', 'code');
        $existing = ShiftEntry::query()->where('site_id', $this->demo->site->id)->whereDate('work_date', '>=', $from->toDateString())->whereDate('work_date', '<=', $to->toDateString())
            ->get()->mapWithKeys(fn (ShiftEntry $e) => [$e->employee_id.':'.$e->work_date->toDateString() => true]);
        $added = false;

        foreach ($this->demo->placements as $username => $placement) {
            for ($date = $from; $date->lte($to); $date = $date->addDay()) {
                $day = $date->toDateString();

                if (isset($existing[$placement->employee_id.':'.$day]) || $placement->start_date->toDateString() > $day || $placement->end_date->toDateString() < $day) {
                    continue;
                }

                $code = $this->code($username, $date);
                app(SaveShiftEntry::class)->handle($this->demo->maker, ['employee_id' => $placement->employee_id, 'assignment_id' => $placement->id, 'work_date' => $day,
                    'kind' => $code === null ? 'off' : 'shift', 'template_id' => $code === null ? null : $templates[$code], 'note' => null], $this->demo->key());
                $added = true;
            }
        }

        if (! $added) {
            return;
        }

        for ($start = $from; $start->lte($to); $start = $start->addDays(31)) {
            $filter = ['from' => $start->toDateString(), 'to' => $start->addDays(30)->min($to)->toDateString(), 'site_id' => $this->demo->site->id];

            if (ShiftEntry::query()->where('site_id', $this->demo->site->id)->where('state', 'draft')->whereDate('work_date', '>=', $filter['from'])->whereDate('work_date', '<=', $filter['to'])->exists()) {
                app(PublishShifts::class)->handle($this->demo->maker, $filter, $this->demo->key());
            }
        }
    }
}
