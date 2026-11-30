@php
    use App\Support\Scope\Access;
    use Illuminate\Support\Facades\Route;

    // Bagian di dalam Lembur. Hanya kosmetik: setiap rute tetap dijaga di server.
    $tabs = [
        ['route' => 'ovt.index', 'active' => ['ovt.index', 'ovt.show'], 'label' => 'common.overtime.requests', 'can' => 'OVT.view'],
        ['route' => 'ovt.export', 'active' => ['ovt.export'], 'label' => 'common.overtime.export', 'can' => 'OVT.export'],
    ];
    $tabs = array_values(array_filter($tabs, fn ($t) => Route::has($t['route']) && Access::allows($t['can'])));
@endphp

@if (count($tabs) > 1)
    <nav aria-label="{{ __('common.time.overtime') }}" class="mb-4 flex flex-wrap gap-2">
        @foreach ($tabs as $tab)
            @php $current = request()->routeIs(...$tab['active']); @endphp
            <a href="{{ route($tab['route']) }}" @if ($current) aria-current="page" @endif
               @class(['inline-flex min-h-11 min-w-11 items-center justify-center rounded-pill px-4 text-sm font-semibold', 'bg-royal text-white' => $current, 'bg-light text-royal hover:bg-white' => ! $current])>{{ __($tab['label']) }}</a>
        @endforeach
    </nav>
@endif
