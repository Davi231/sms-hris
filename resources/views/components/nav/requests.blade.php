@php
    use App\Support\Scope\Access;
    use Illuminate\Support\Facades\Route;

    // Jenis pengajuan di portal Employee. Hanya kosmetik: setiap rute tetap dijaga di server.
    $tabs = [
        ['route' => 'lev.mine', 'label' => 'common.requests.leave', 'can' => 'LEV.view'],
        ['route' => 'ovt.mine', 'label' => 'common.requests.overtime', 'can' => 'OVT.view'],
        ['route' => 'rei.mine', 'label' => 'common.requests.reimbursement', 'can' => 'REI.view'],
    ];
    $tabs = array_values(array_filter($tabs, fn ($t) => Route::has($t['route']) && Access::allows($t['can'])));
@endphp

@if (count($tabs) > 1)
    <nav aria-label="{{ __('common.nav.employee.requests') }}" class="mb-4 grid grid-flow-col auto-cols-fr gap-2">
        @foreach ($tabs as $tab)
            @php $current = request()->routeIs($tab['route']); @endphp
            <a href="{{ route($tab['route']) }}" @if ($current) aria-current="page" @endif
               @class(['inline-flex min-h-11 items-center justify-center rounded-pill px-4 text-sm font-semibold', 'bg-royal text-white' => $current, 'bg-light text-royal hover:bg-white' => ! $current])>{{ __($tab['label']) }}</a>
        @endforeach
    </nav>
@endif
