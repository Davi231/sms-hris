<?php

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Modules\Employee\Actions\ApplyEmployeeImport;
use App\Modules\Employee\Actions\DeactivateEmployee;
use App\Modules\Employee\Actions\PreviewEmployeeImport;
use App\Modules\Employee\Models\Employee;
use App\Support\Audit\AuditLog;
use App\Support\Time\BusinessDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Support\EmployeeFixtures as F;
use Tests\Support\OrgFixtures as O;

/*
| EMP-003: impor dengan preview dan validasi per baris; duplikat ditolak dengan alasan; mode penerapan dari parameter (TODO-DEC-01).
*/

beforeEach(fn () => F::boot());

function empImportRow(array $override = []): array
{
    return $override + ['full_name' => 'Rina Wulandari', 'nik' => F::nik(), 'birth_date' => '1993-02-02', 'join_date' => BusinessDate::today(), 'unit_code' => 'OPS', 'position_code' => 'POS-OPS'];
}

function empImporter(): User
{
    return F::hr();
}

describe('preview', function () {
    it('reads JSON or CSV row by row, writes nothing, and shows the NIK only masked', function () {
        F::org('OPS');
        $rows = [empImportRow(['nik' => '3171000000000011']), empImportRow(['full_name' => 'Dewi', 'nik' => '3171000000000022'])];

        $json = app(PreviewEmployeeImport::class)->handle(empImporter(), json_encode($rows), 'json');
        $csv = "full_name,nik,join_date,unit_code,position_code\nAgus,3171000000000033,".BusinessDate::today().",OPS,POS-OPS\n";
        $fromCsv = app(PreviewEmployeeImport::class)->handle(empImporter(), $csv, 'csv');

        expect($json['valid'])->toBeTrue()->and($json['valid_count'])->toBe(2)->and($json['rows'][0]['nik_masked'])->toBe('3171••••••••0011')->and($fromCsv['valid'])->toBeTrue()
            ->and(Employee::count())->toBe(0)->and(json_encode($json))->not->toContain('3171000000000011');
    });

    it('rejects bad rows with a reason each: duplicates, format, codes, dates', function () {
        F::org('OPS');
        $existing = F::active(null, ['nik' => '3171000000000099'], F::org('OLD'));
        app(DeactivateEmployee::class)->handle(F::hr(), $existing, 'selesai', 'd1');
        $rows = [
            empImportRow(['nik' => '3171000000000099']),                       // duplikat DB (nonaktif)
            empImportRow(['nik' => '3171000000000044']),
            empImportRow(['nik' => '3171000000000044']),                       // duplikat di berkas
            empImportRow(['nik' => '123']),                                     // format
            empImportRow(['unit_code' => 'TIDAK-ADA']),                         // kode unit
            empImportRow(['position_code' => 'POS-OLD']),                       // jabatan milik unit lain
            empImportRow(['full_name' => '']),                                  // wajib
            empImportRow(['join_date' => 'bukan tanggal']),
            empImportRow(['birth_date' => '2999-01-01']),
            empImportRow(['nik' => '3171000000000055']),                       // valid
        ];

        $preview = app(PreviewEmployeeImport::class)->handle(empImporter(), json_encode($rows), 'json');

        expect($preview['valid'])->toBeFalse()->and($preview['valid_count'])->toBe(2) // baris pertama dari nik ganda tetap valid, baris kedua ditolak
            ->and(array_map(fn ($r) => $r['errors'] === [], $preview['rows']))->toBe([false, true, false, false, false, false, false, false, false, true]);
        foreach ($preview['rows'] as $row) {
            expect($row['line'])->toBeInt();
        }
        expect($preview['rows'][0]['errors'][0])->toBe(__('emp::emp.errors.nik_duplicate'));
    });

    it('limits size, rows and columns, and rejects unreadable files', function () {
        F::org('OPS');
        $preview = app(PreviewEmployeeImport::class);
        $actor = empImporter();

        expect(fn () => $preview->handle($actor, '{bukan json', 'json'))->toThrow(ValidationException::class)
            ->and(fn () => $preview->handle($actor, str_repeat('a', 1100000), 'json'))->toThrow(ValidationException::class)
            ->and(fn () => $preview->handle($actor, json_encode(array_fill(0, 501, empImportRow())), 'json'))->toThrow(ValidationException::class)
            ->and(fn () => $preview->handle($actor, "full_name,nik\nX,1\n", 'csv'))->toThrow(ValidationException::class)
            ->and(fn () => $preview->handle($actor, '[]', 'json'))->toThrow(ValidationException::class);
    });

    it('flags rows for units outside the importer scope', function () {
        [$unitA] = F::org('OPS');
        F::org('ELSEWHERE');
        $scoped = F::hr([['unit', $unitA]]);
        $rows = [empImportRow(['nik' => '3171000000000071']), empImportRow(['nik' => '3171000000000072', 'unit_code' => 'ELSEWHERE', 'position_code' => 'POS-ELSEWHERE'])];

        $preview = app(PreviewEmployeeImport::class)->handle($scoped, json_encode($rows), 'json');

        expect(array_map(fn ($r) => $r['errors'] === [], $preview['rows']))->toBe([true, false]);
    });

    it('needs EMP.import', function () {
        expect(fn () => app(PreviewEmployeeImport::class)->handle(O::user(['EMP.view', 'EMP.create']), '[]', 'json'))->toThrow(AuthorizationException::class);
    });
});

describe('apply', function () {
    it('creates draft employees with sequential numbers, once, with a critical audit entry', function () {
        F::org('OPS');
        $content = json_encode([empImportRow(['nik' => '3171000000000081']), empImportRow(['full_name' => 'Kedua', 'nik' => '3171000000000082'])]);
        $actor = empImporter();

        $summary = app(ApplyEmployeeImport::class)->handle($actor, $content, 'json', 'imp1');
        $again = app(ApplyEmployeeImport::class)->handle($actor, $content, 'json', 'imp1');

        expect($summary)->toBe(['created' => 2, 'skipped' => 0])->and($again)->toBeNull()->and(Employee::orderBy('id')->pluck('employee_number')->all())->toBe(['EMP-000001', 'EMP-000002'])
            ->and(Employee::where('status', 'draft')->count())->toBe(2);
        $entry = AuditLog::where('action', 'employee.import.applied')->sole();
        expect($entry->critical)->toBeTrue()->and($entry->metadata['created'])->toBe(2)->and(json_encode($entry->metadata))->not->toContain('3171000000000081');
    });

    it('applies nothing by default when any row is invalid (all or nothing), and consumes no employee numbers', function () {
        F::org('OPS');
        $content = json_encode([empImportRow(['nik' => '3171000000000091']), empImportRow(['nik' => '9'])]);

        expect(fn () => app(ApplyEmployeeImport::class)->handle(empImporter(), $content, 'json', 'imp1'))->toThrow(ValidationException::class);
        expect(Employee::count())->toBe(0);
        expect(F::draft()->employee_number)->toBe('EMP-000001');
    });

    it('applies only the valid rows when the parameter says valid_only', function () {
        F::org('OPS');
        SystemParameter::create(['key' => 'emp.import_commit_mode', 'value' => 'valid_only', 'effective_from' => '2020-01-01', 'version' => 1, 'status' => 'approved']);
        $content = json_encode([empImportRow(['nik' => '3171000000000101']), empImportRow(['nik' => '9']), empImportRow(['nik' => '3171000000000102'])]);

        expect(app(ApplyEmployeeImport::class)->handle(empImporter(), $content, 'json', 'imp1'))->toBe(['created' => 2, 'skipped' => 1])->and(Employee::count())->toBe(2);
    });

    it('re-checks the file at apply time and never trusts a previous preview', function () {
        F::org('OPS');
        $content = json_encode([empImportRow(['nik' => '3171000000000111'])]);
        app(PreviewEmployeeImport::class)->handle(empImporter(), $content, 'json');
        F::active(null, ['nik' => '3171000000000111'], F::org('NEWER')); // NIK terdaftar setelah preview

        expect(fn () => app(ApplyEmployeeImport::class)->handle(empImporter(), $content, 'json', 'imp1'))->toThrow(ValidationException::class)->and(Employee::count())->toBe(1);
    });

    it('needs EMP.import and respects the unit scope on every row', function () {
        [$unit] = F::org('OPS');
        F::org('ELSEWHERE');
        $content = json_encode([empImportRow(['nik' => '3171000000000121', 'unit_code' => 'ELSEWHERE', 'position_code' => 'POS-ELSEWHERE'])]);

        expect(fn () => app(ApplyEmployeeImport::class)->handle(O::user(['EMP.view', 'EMP.create']), $content, 'json', 'imp1'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(ApplyEmployeeImport::class)->handle(F::hr([['unit', $unit]]), $content, 'json', 'imp2'))->toThrow(ValidationException::class)
            ->and(Employee::count())->toBe(0);
    });
});
