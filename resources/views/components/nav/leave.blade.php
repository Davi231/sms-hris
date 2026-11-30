@php
    use App\Support\Scope\Access;
    use Illuminate\Support\Facades\Route;

    // Bagian di dalam Cuti. Hanya kosmetik: setiap rute tetap dijaga di server.
    $tabs = [
        ['route' => 'lev.index', 'active' => ['lev.index', 'lev.show', 'lev.create'], 'label' => 'common.leave.requests'],
        ['route' => 'lev.calendar', 'active' => ['lev.calendar'], 'label' => 'common.leave.calendar'],
        ['route' => 'lev.balances', 'active' => ['lev.balances'], 'label' => 'common.leave.balances'],
        ['route' => 'lev.types', 'active' => ['lev.types'], 'label' => 'common.leave.types'],
        ['route' => 'lev.recap', 'active' => ['lev.recap'], 'label' => 'common.leave.recap'],
    ];
    $tabs = Access::allows('LEV.view') ? array_values(array_filter($tabs, fn ($t) => Route::has($t['route']))) : [];
@endphp

@if (count($tabs) > 1)
    <nav aria-label="{{ __('common.time.leave') }}" class="mb-4 flex flex-wrap gap-2">
        @foreach ($tabs as $tab)
            @php $current = request()->routeIs(...$tab['active']); @endphp
            <a href="{{ route($tab['route']) }}" @if ($current) aria-current="page" @endif
               @class(['inline-flex min-h-11 min-w-11 items-center justify-center rounded-pill px-4 text-sm font-semibold', 'bg-royal text-white' => $current, 'bg-light text-royal hover:bg-white' => ! $current])>{{ __($tab['label']) }}</a>
        @endforeach
    </nav>
@endif
