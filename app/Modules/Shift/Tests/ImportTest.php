<?php

use App\Modules\Config\Models\SystemParameter;
use App\Modules\Shift\Actions\ApplyShiftImport;
use App\Modules\Shift\Actions\PreviewShiftImport;
use App\Modules\Shift\Models\ShiftEntry;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures;
use Tests\Support\ShiftFixtures as F;

/*
| FR-05 impor jadwal (CSV): preview per baris dengan alasan, baris valid menjadi draf (publikasi tetap terpisah). Mode penerapan =
| parameter shf.import_commit_mode (bawaan semua-atau-tidak-sama-sekali). Karyawan di luar akses tidak dibedakan dari yang tidak ada.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
    $this->slot = AssignmentFixtures::slot();
    $this->andi = F::placed($this->slot, AssignmentFixtures::employee(['full_name' => 'Andi Impor']));
    $this->morning = F::template(['code' => 'PAGI']);
});

afterEach(fn () => Carbon::setTestNow());

function csv(array $rows, string $header = 'employee_number,work_date,template_code,note'): string
{
    return $header."\n".implode("\n", array_map(fn (array $r) => implode(',', $r), $rows))."\n";
}

it('previews without writing, then saves drafts', function () {
    $number = $this->andi->employee->employee_number;
    $file = csv([[$number, F::day(), 'pagi', ''], [$number, F::day(1), 'OFF', 'Istirahat']]);
    $preview = app(PreviewShiftImport::class)->handle(F::admin(), $file);

    expect($preview['valid'])->toBeTrue()->and($preview['valid_count'])->toBe(2)->and($preview['rows'][0]['name'])->toBe('Andi Impor')->and(ShiftEntry::count())->toBe(0);

    $result = app(ApplyShiftImport::class)->handle(F::admin(), $file, 'i1');
    expect($result)->toBe(['created' => 2, 'skipped' => 0])->and(ShiftEntry::where('source', 'import')->where('state', 'draft')->count())->toBe(2)
        ->and(ShiftEntry::where('kind', 'off')->sole()->note)->toBe('Istirahat')->and(AuditLog::where('action', 'shift.import.applied')->sole()->critical)->toBeTrue()
        ->and(app(ApplyShiftImport::class)->handle(F::admin(), $file, 'i1'))->toBeNull();
});

it('reports every bad row, and by default saves nothing', function () {
    $number = $this->andi->employee->employee_number;
    $outsider = F::placed()->employee->employee_number;
    $file = csv([
        [$number, F::day(), 'PAGI', ''], [$number, F::day(), 'PAGI', ''], [$number, 'besok', 'PAGI', ''], [$number, F::day(2), 'TIDAKADA', ''],
        [$number, F::day(200), 'PAGI', ''], ['EMP-999999', F::day(), 'PAGI', ''], [$outsider, F::day(), 'PAGI', ''],
    ]);
    $local = F::admin([['site', $this->slot['site']->id]]);
    $preview = app(PreviewShiftImport::class)->handle($local, $file);

    expect($preview['valid_count'])->toBe(1)->and($preview['valid'])->toBeFalse()
        ->and($preview['rows'][5]['errors'])->toBe($preview['rows'][6]['errors'])->and($preview['rows'][6]['name'])->toBeNull()
        ->and(fn () => app(ApplyShiftImport::class)->handle($local, $file, 'i1'))->toThrow(ValidationException::class)->and(ShiftEntry::count())->toBe(0);

    SystemParameter::create(['key' => 'shf.import_commit_mode', 'version' => 1, 'value' => 'valid_only', 'status' => 'approved', 'effective_from' => '2026-01-01']);
    expect(app(ApplyShiftImport::class)->handle($local, $file, 'i2'))->toBe(['created' => 1, 'skipped' => 6]);
});

it('blocks rows that overlap each other', function () {
    $number = $this->andi->employee->employee_number;
    F::night(['code' => 'MALAM']);
    F::template(['code' => 'SUBUH', 'start_time' => '05:00', 'end_time' => '13:00', 'break_start' => null, 'break_minutes' => 0]);
    $preview = app(PreviewShiftImport::class)->handle(F::admin(), csv([[$number, F::day(), 'MALAM', ''], [$number, F::day(1), 'SUBUH', '']]));

    expect($preview['valid_count'])->toBe(0);
});

it('rejects unreadable files and actors without the permission', function () {
    $preview = fn (string $content, $actor = null) => fn () => app(PreviewShiftImport::class)->handle($actor ?? F::admin(), $content);

    expect($preview(''))->toThrow(ValidationException::class)->and($preview("a,b\n1,2\n"))->toThrow(ValidationException::class)
        ->and($preview("employee_number,work_date,template_code\n"))->toThrow(ValidationException::class)
        ->and($preview(str_repeat('x', 1048577)))->toThrow(ValidationException::class)
        ->and($preview(csv([['E', F::day(), 'PAGI', '']]), F::editor()))->toThrow(AuthorizationException::class)
        ->and($preview(csv([['E', F::day(), 'PAGI', '']]), F::viewer()))->toThrow(AuthorizationException::class);
});
