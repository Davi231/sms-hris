<?php

namespace App\Modules\Shift;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Assignment\AssignmentIntegrations;
use App\Modules\Config\Parameters;
use App\Modules\Shift\Listeners\ApplyShiftOutcome;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class ShiftServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'shf';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // TODO-DEC-02: aturan jadwal belum diputuskan; bawaan tidak membatasi di luar tumpang tindih.
            'shf.min_rest_minutes' => ['value' => 0, 'dec' => 'DEC-02', 'note' => 'Jeda minimum antar shift (menit); 0 = tidak diterapkan', 'min' => 0, 'max' => 2880, 'critical' => true],
            'shf.max_range_days' => ['value' => 62, 'dec' => 'DEC-02', 'note' => 'Rentang tanggal terpanjang sekali publikasi atau jadwal massal', 'min' => 1, 'max' => 366, 'critical' => true],
            'shf.import_commit_mode' => ['value' => 'all_or_nothing', 'dec' => 'DEC-02', 'note' => 'Impor jadwal: semua baris atau hanya yang valid', 'allowed' => ['all_or_nothing', 'valid_only'], 'critical' => true],
        ]));

        $this->callAfterResolving(ApprovalTypes::class, fn (ApprovalTypes $types) => $types->register('shf.correction'));
        $this->app->tag([ShiftReminders::class], 'ntf.reminder_sources');
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyShiftOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyShiftOutcome::class, 'finalized']);

        // ASN-003: penempatan tidak berubah selama ada jadwal terbit di luar periodenya yang baru.
        $this->app->make(AssignmentIntegrations::class)->registerPeriodGuard(fn (...$arguments) => $this->app->make(ShiftPlacementGuard::class)->check(...$arguments));
    }
}
