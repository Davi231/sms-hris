<?php

namespace App\Modules\Employee;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Config\Parameters;
use App\Modules\Document\DocumentOwners;
use App\Modules\Employee\Listeners\ApplyEmployeeOutcome;
use App\Modules\Employee\Models\Employee;
use App\Modules\Organization\OrgReferences;
use App\Support\Module\ModuleServiceProvider;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Event;

class EmployeeServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'emp';
    }

    public function register(): void
    {
        $this->app->singleton(EmployeeReferences::class);
        $this->app->singleton(EmployeeIntegrations::class);
        $this->app->singleton(EmployeePanels::class);

        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // TODO-DEC-01: definisi employee, penomoran, dan kebijakan perubahan profil belum diputuskan
            'emp.number_prefix' => ['value' => 'EMP', 'dec' => 'DEC-01', 'note' => 'Awalan nomor employee', 'max' => 10, 'critical' => false],
            'emp.number_digits' => ['value' => 6, 'dec' => 'DEC-01', 'note' => 'Jumlah digit urutan nomor employee', 'min' => 4, 'max' => 10, 'critical' => false],
            'emp.sensitive_fields' => ['value' => ['nik', 'full_name', 'birth_date'], 'dec' => 'DEC-01', 'note' => 'Field identitas yang perubahannya butuh approval', 'type' => 'string_list',
                'allowed' => ['nik', 'full_name', 'birth_date', 'birth_place', 'gender'], 'critical' => true],
            'emp.import_commit_mode' => ['value' => 'all_or_nothing', 'dec' => 'DEC-01', 'note' => 'Impor: semua baris atau hanya yang valid', 'allowed' => ['all_or_nothing', 'valid_only'], 'critical' => true],
        ]));

        $this->callAfterResolving(ApprovalTypes::class, function (ApprovalTypes $types) {
            $types->register('emp.identity');
            $types->register('emp.bank');
        });
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyEmployeeOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyEmployeeOutcome::class, 'finalized']);

        // EX-ORG: unit/jabatan yang dipakai employee (belum nonaktif) tidak boleh dinonaktifkan.
        $references = $this->app->make(OrgReferences::class);
        $count = fn (string $column) => fn (int $id, CarbonInterface $on): int => Employee::query()->where('status', '!=', 'inactive')
            ->whereIn('id', $this->app->make(EmployeeEmploymentReader::class)->employeeIdsWhere($column, [$id], $on))->count();
        $references->register('unit', $count('unit_id'));
        $references->register('position', $count('position_id'));

        // Dokumen milik employee: scope dokumen (unit, akun) diturunkan di SERVER dari employee, bukan dari kiriman klien.
        $this->app->make(DocumentOwners::class)->register('employee', function (int $id): ?array {
            $employee = Employee::query()->find($id);

            return $employee === null ? null : ['owner_id' => $employee->id, 'owner_user_id' => $employee->user_id, 'unit_id' => $employee->currentEmployment()?->unit_id];
        });
    }
}
