<?php

namespace App\Modules\Assignment;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Client\ClientIntegrations;
use App\Modules\Config\Parameters;
use App\Modules\Employee\EmployeeIntegrations;
use App\Modules\Employee\EmployeePanels;
use App\Modules\Employee\EmployeeReferences;
use App\Modules\Employee\Models\Employee;
use App\Modules\Organization\OrgReferences;
use App\Modules\Project\Models\Project;
use App\Modules\Project\ProjectIntegrations;
use App\Modules\Site\Models\Site;
use App\Modules\Site\SiteIntegrations;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Http\Request;

class AssignmentServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'asn';
    }

    public function register(): void
    {
        $this->app->singleton(AssignmentIntegrations::class);

        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // TODO-DEC-01: SOP penempatan belum diputuskan; nilai bawaan paling ketat.
            'asn.backdate_max_days' => ['value' => 0, 'dec' => 'DEC-01', 'note' => 'Tanggal mulai/mutasi boleh mundur sejauh ini (hari). Naikkan sementara untuk memasukkan data penempatan lama', 'min' => 0, 'max' => 3650, 'critical' => true],
            'asn.allow_multi_assignment' => ['value' => false, 'dec' => 'DEC-01', 'note' => 'Izinkan penempatan bersamaan (cek bentrok jadwal baru ada setelah SHF)', 'critical' => true],
            // TODO-DEC-08: pembatasan pencarian employee lewat nomor.
            'asn.lookup_per_minute' => ['value' => 20, 'dec' => 'DEC-08', 'note' => 'Batas pencarian nomor employee per pengguna per menit', 'min' => 1, 'max' => 200, 'critical' => true],
        ]));
    }

    protected function bootModule(): void
    {
        // ASN-004 pada detail karyawan.
        $this->app->make(EmployeePanels::class)->register('placements', 'asn::asn.ui.tab', 'ASN.view', function (Employee $employee, Request $request) {
            $on = (string) $request->query('on', '');
            $on = preg_match('/^\d{4}-\d{2}-\d{2}$/', $on) ? $on : '';
            $rows = $this->app->make(AssignmentScope::class)->apply(Assignment::query(), $request->user(), 'ASN.view')->where('employee_id', $employee->id)
                ->when($on !== '', fn ($q) => $q->covering($on))->with(['project', 'site'])->orderByDesc('start_date')->orderByDesc('id')->limit(100)->get();

            return view('asn::employee_panel', ['employee' => $employee, 'rows' => $rows, 'on' => $on, 'positions' => $this->app->make(PositionNames::class)->for($rows->pluck('position_id')->all())]);
        });

        $open = fn () => Assignment::query()->withStatus('open');

        // PRO-004: penempatan belum selesai menghalangi penutupan proyek (hanya nomor employee yang disebut), lepas site, dan pemendekan periode.
        $projects = $this->app->make(ProjectIntegrations::class);
        $projects->registerBlockers('assignments', fn (int $projectId) => $open()->where('project_id', $projectId)->with('employee')->orderBy('id')->get()
            ->map(fn (Assignment $a) => ['label' => $a->employee->employee_number])->all());
        $projects->registerSiteUsage(fn (int $projectId, int $siteId) => $open()->where('project_id', $projectId)->where('site_id', $siteId)->count());
        $projects->registerEndDateGuard(fn (int $projectId, string $end) => Assignment::query()->whereNull('cancelled_at')->where('project_id', $projectId)->whereDate('end_date', '>', $end)->count());

        // SITE-004: penempatan belum selesai menahan penonaktifan site.
        $this->app->make(SiteIntegrations::class)->registerOpenUsage(fn (int $siteId) => $open()->where('site_id', $siteId)->count());

        // CLI-004: employee unik yang ditempatkan hari ini; bila pengguna dibatasi, hanya pada proyek atau site dalam jangkauannya.
        $this->app->make(ClientIntegrations::class)->registerSummary('employees_placed', fn (int $clientId, ?array $reach = null) => Assignment::query()->withStatus('active')
            ->whereIn('project_id', Project::query()->where('client_id', $clientId)->select('id'))
            ->when($reach !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('assignments.project_id', $reach['projects'])->orWhereIn('assignments.site_id', $reach['sites'])))
            ->distinct()->count('employee_id'));

        $this->app->make(EmployeeReferences::class)->register(fn (int $employeeId) => $open()->where('employee_id', $employeeId)->count());
        $this->app->make(OrgReferences::class)->register('position', fn (int $positionId) => $open()->where('position_id', $positionId)->count());

        // EMP-001: filter dan nama site di direktori karyawan, dari penempatan berjalan.
        $this->app->make(EmployeeIntegrations::class)->registerSites(
            fn (mixed $visible) => Site::query()->whereIn('id', Assignment::query()->withStatus('active')->whereIn('employee_id', $visible)->select('site_id'))->orderBy('name')->pluck('name', 'id')->all(),
            fn (array $employeeIds) => Assignment::query()->withStatus('active')->whereIn('employee_id', $employeeIds)->with('site')->get()->groupBy('employee_id')
                ->map(fn ($rows) => $rows->pluck('site.name')->values()->all())->all(),
        );

        // EMP: scope proyek/site/wilayah pada data employee mengikuti penempatan yang berjalan hari ini.
        $column = ['project' => 'assignments.project_id', 'site' => 'assignments.site_id'];
        $this->app->make(EmployeeIntegrations::class)->registerPlacementScope(
            function (int $employeeId) {
                $current = Assignment::query()->withStatus('active')->where('employee_id', $employeeId)->with('site')->get();

                return ['project' => $current->pluck('project_id')->all(), 'site' => $current->pluck('site_id')->all(), 'region' => $current->pluck('site.region_id')->filter()->values()->all()];
            },
            fn (string $type, array $refs) => Assignment::query()->withStatus('active')->select('assignments.employee_id')
                ->when(isset($column[$type]), fn ($q) => $q->whereIn($column[$type], $refs), fn ($q) => $q->whereIn('assignments.site_id', Site::query()->whereIn('region_id', $refs)->select('id'))),
        );
    }
}
