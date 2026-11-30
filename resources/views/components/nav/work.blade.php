@php
    use App\Support\Scope\Access;
    use Illuminate\Support\Facades\Route;

    // Bagian Pekerjaan & KPI. Hanya kosmetik: setiap rute tetap dijaga di server.
    $tabs = [
        ['route' => 'wrk.index', 'active' => ['wrk.index', 'wrk.show'], 'label' => 'common.work.reports', 'can' => 'WRK.view'],
        ['route' => 'frm.index', 'active' => ['frm.index', 'frm.show', 'frm.create', 'frm.preview', 'frm.fields.*'], 'label' => 'common.work.templates', 'can' => 'FRM.view'],
        ['route' => 'frm.applicable', 'active' => ['frm.applicable'], 'label' => 'common.work.applicable', 'can' => 'FRM.view'],
        ['route' => 'kpi.index', 'active' => ['kpi.index', 'kpi.show', 'kpi.assign.*'], 'label' => 'common.work.kpi', 'can' => 'KPI.view'],
        ['route' => 'kpi.templates', 'active' => ['kpi.templates', 'kpi.templates.*', 'kpi.indicators.*'], 'label' => 'common.work.kpi_templates', 'can' => 'KPI.view'],
        ['route' => 'per.index', 'active' => ['per.index', 'per.show', 'per.create'], 'label' => 'common.work.performance', 'can' => 'PER.view'],
    ];
    $tabs = array_values(array_filter($tabs, fn ($t) => Route::has($t['route']) && Access::allows($t['can'])));
@endphp

@if (count($tabs) > 1)
    <nav aria-label="{{ __('common.nav.management.work_kpi') }}" class="mb-4 flex gap-4 overflow-x-auto border-b border-line">
        @foreach ($tabs as $tab)
            @php $current = request()->routeIs(...$tab['active']); @endphp
            <a href="{{ route($tab['route']) }}" @if ($current) aria-current="page" @endif
               @class(['inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center border-b-2 px-1 text-sm font-semibold', 'border-royal text-royal' => $current, 'border-transparent text-muted hover:text-navy' => ! $current])>{{ __($tab['label']) }}</a>
        @endforeach
    </nav>
@endif
