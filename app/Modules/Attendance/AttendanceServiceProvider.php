<?php

namespace App\Modules\Attendance;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Attendance\Listeners\ApplyAttendanceOutcome;
use App\Modules\Config\Parameters;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class AttendanceServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'att';
    }

    public function register(): void
    {
        $this->app->singleton(AttendanceIntegrations::class);

        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // Nilai sementara (keputusan pemilik proyek 2026-11-28 atas usulan pengembang; bukan dari PRD). TODO-DEC-02
            'att.clock_in_open_minutes' => ['value' => 60, 'dec' => 'DEC-02', 'note' => 'Clock in dibuka sekian menit sebelum shift mulai', 'min' => 0, 'max' => 720, 'critical' => true],
            'att.clock_out_grace_minutes' => ['value' => 480, 'dec' => 'DEC-02', 'note' => 'Batas clock out sekian menit setelah shift selesai', 'min' => 0, 'max' => 1440, 'critical' => true],
            'att.late_tolerance_minutes' => ['value' => 0, 'dec' => 'DEC-02', 'note' => 'Toleransi terlambat (menit); hanya menandai, tidak memotong gaji', 'min' => 0, 'max' => 240, 'critical' => true],
            'att.outside_radius' => ['value' => 'exception', 'dec' => 'DEC-02', 'note' => 'Di luar radius: exception untuk ditinjau atau ditolak', 'allowed' => ['exception', 'reject'], 'critical' => true],
            'att.max_accuracy_m' => ['value' => 0, 'dec' => 'DEC-02', 'note' => 'Akurasi GPS terburuk tanpa tinjauan (meter); 0 = tidak diterapkan', 'min' => 0, 'max' => 10000, 'critical' => true],
            'att.correction_evidence_required' => ['value' => true, 'dec' => 'DEC-02', 'note' => 'Koreksi wajib melampirkan bukti (ATT-003)', 'critical' => true],
            'att.max_range_days' => ['value' => 62, 'dec' => 'DEC-02', 'note' => 'Rentang tanggal terpanjang rekap dan ekspor absensi', 'min' => 1, 'max' => 366, 'critical' => true],
            'att.import_commit_mode' => ['value' => 'all_or_nothing', 'dec' => 'DEC-02', 'note' => 'Impor absensi: semua baris atau hanya yang valid', 'allowed' => ['all_or_nothing', 'valid_only'], 'critical' => true],
        ]));

        $this->callAfterResolving(ApprovalTypes::class, fn (ApprovalTypes $types) => $types->register('att.correction'));
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyAttendanceOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyAttendanceOutcome::class, 'finalized']);
    }
}
