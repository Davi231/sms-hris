@php
    use App\Support\Scope\Access;
    use Illuminate\Support\Facades\Route;

    // Pengalih bagian Waktu (absensi, cuti, lembur, jadwal). Hanya kosmetik: setiap rute tetap dijaga di server.
    $tabs = [
        ['route' => 'att.index', 'active' => ['att.*'], 'label' => 'common.time.attendance', 'can' => ['ATT.view']],
        ['route' => 'lev.index', 'active' => ['lev.*'], 'label' => 'common.time.leave', 'can' => ['LEV.view']],
        ['route' => 'ovt.index', 'active' => ['ovt.*'], 'label' => 'common.time.overtime', 'can' => ['OVT.view']],
        ['route' => 'shf.index', 'active' => ['shf.index', 'shf.entry', 'shf.bulk'], 'label' => 'common.time.schedules', 'can' => ['SHF.view']],
        ['route' => 'shf.publish', 'active' => ['shf.publish', 'shf.corrections.*'], 'label' => 'common.time.publish', 'can' => ['SHF.publish', 'SHF.manage', 'SHF.edit', 'SHF.correct']],
        ['route' => 'shf.templates', 'active' => ['shf.templates'], 'label' => 'common.time.templates', 'can' => ['SHF.view']],
        ['route' => 'shf.patterns', 'active' => ['shf.patterns'], 'label' => 'common.time.patterns', 'can' => ['SHF.view']],
        ['route' => 'shf.import', 'active' => ['shf.import'], 'label' => 'common.time.import', 'can' => ['SHF.import', 'SHF.manage']],
    ];
    $tabs = array_values(array_filter($tabs, fn ($t) => Route::has($t['route']) && collect($t['can'])->contains(fn ($p) => Access::allows($p))));
@endphp

@if (count($tabs) > 1)
    <nav aria-label="{{ __('common.nav.management.time') }}" class="mb-4 flex gap-4 overflow-x-auto border-b border-line">
        @foreach ($tabs as $tab)
            @php $current = request()->routeIs(...$tab['active']); @endphp
            <a href="{{ route($tab['route']) }}" @if ($current) aria-current="page" @endif
               @class(['inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center border-b-2 px-1 text-sm font-semibold', 'border-royal text-royal' => $current, 'border-transparent text-muted hover:text-navy' => ! $current])>{{ __($tab['label']) }}</a>
        @endforeach
    </nav>
@endif
