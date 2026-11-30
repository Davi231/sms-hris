@php
    use App\Support\Scope\Access;
    use Illuminate\Support\Facades\Route;

    // Bagian di dalam Absensi. Hanya kosmetik: setiap rute tetap dijaga di server.
    $tabs = [
        ['route' => 'att.index', 'active' => ['att.index', 'att.show'], 'label' => 'common.attendance.daily', 'can' => ['ATT.view']],
        ['route' => 'att.recap', 'active' => ['att.recap'], 'label' => 'common.attendance.recap', 'can' => ['ATT.view']],
        ['route' => 'att.corrections', 'active' => ['att.corrections*'], 'label' => 'common.attendance.corrections', 'can' => ['ATT.view', 'ATT.review', 'ATT.correct', 'ATT.manage']],
        ['route' => 'att.import', 'active' => ['att.import'], 'label' => 'common.attendance.import', 'can' => ['ATT.import', 'ATT.manage']],
        ['route' => 'att.policies', 'active' => ['att.policies'], 'label' => 'common.attendance.policies', 'can' => ['ATT.view']],
    ];
    $tabs = array_values(array_filter($tabs, fn ($t) => Route::has($t['route']) && collect($t['can'])->contains(fn ($p) => Access::allows($p))));
@endphp

@if (count($tabs) > 1)
    <nav aria-label="{{ __('common.time.attendance') }}" class="mb-4 flex flex-wrap gap-2">
        @foreach ($tabs as $tab)
            @php $current = request()->routeIs(...$tab['active']); @endphp
            <a href="{{ route($tab['route']) }}" @if ($current) aria-current="page" @endif
               @class(['inline-flex min-h-11 min-w-11 items-center justify-center rounded-pill px-4 text-sm font-semibold', 'bg-royal text-white' => $current, 'bg-light text-royal hover:bg-white' => ! $current])>{{ __($tab['label']) }}</a>
        @endforeach
    </nav>
@endif
