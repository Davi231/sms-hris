<?php

namespace App\Modules\Leave;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Attendance\AttendanceIntegrations;
use App\Modules\Config\Parameters;
use App\Modules\Leave\Listeners\ApplyLeaveOutcome;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as ViewContract;

class LeaveServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'lev';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // TODO-DEC-02: aturan cuti belum diputuskan; bawaan paling ketat.
            'lev.backdate_max_days' => ['value' => 0, 'dec' => 'DEC-02', 'note' => 'Karyawan boleh mengajukan mundur sekian hari (HR tidak dibatasi)', 'min' => 0, 'max' => 366, 'critical' => true],
            'lev.max_days_per_request' => ['value' => 62, 'dec' => 'DEC-02', 'note' => 'Rentang tanggal terpanjang satu pengajuan', 'min' => 1, 'max' => 366, 'critical' => true],
        ]));

        $this->callAfterResolving(ApprovalTypes::class, fn (ApprovalTypes $types) => $types->register('lev.request'));
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyLeaveOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyLeaveOutcome::class, 'finalized']);

        // LEV-004: cuti disetujui menandai tanggal pada absensi (menolak clock in, koreksi, impor; status "cuti" pada rekap).
        $this->app->make(AttendanceIntegrations::class)->registerLeave(fn (iterable $ids, string $from, string $to) => $this->app->make(LeaveReader::class)->approved($ids, $from, $to));

        // LEV-003 "muncul di kalender": tanda cuti pada grid jadwal dan jadwal karyawan. Jadwalnya sendiri tidak diubah.
        View::composer(['shf::index', 'shf::mine'], function (ViewContract $view) {
            $data = $view->getData();
            $ids = isset($data['employees']) ? collect($data['employees']->items())->pluck('id') : collect([$data['employee']?->id ?? null])->filter();
            $dates = collect($data['dates'] ?? []);
            $days = $ids->isEmpty() || $dates->isEmpty() ? collect() : $this->app->make(LeaveReader::class)->approved($ids, $dates->first()->toDateString(), $dates->last()->toDateString());
            $view->with('leaveDays', $days->mapWithKeys(fn (array $d) => [$d['employee_id'].':'.$d['date'] => true]));
        });
    }
}
