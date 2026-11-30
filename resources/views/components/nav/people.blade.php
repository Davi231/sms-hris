@php
    use App\Support\Scope\Access;
    use Illuminate\Support\Facades\Route;

    // Pengalih bagian Orang & Organisasi. Hanya kosmetik: setiap rute tetap dijaga di server.
    $tabs = [
        ['route' => 'emp.index', 'active' => 'emp.*', 'label' => 'common.people.employees', 'can' => 'EMP.view'],
        ['route' => 'org.index', 'active' => 'org.*', 'label' => 'common.people.organization', 'can' => 'ORG.view'],
    ];
    $tabs = array_values(array_filter($tabs, fn ($t) => Route::has($t['route']) && Access::allows($t['can'])));
@endphp

@if (count($tabs) > 1)
    <nav aria-label="{{ __('common.nav.management.people_organization') }}" class="mb-4 flex gap-4 overflow-x-auto border-b border-line">
        @foreach ($tabs as $tab)
            @php $current = request()->routeIs($tab['active']); @endphp
            <a href="{{ route($tab['route']) }}" @if ($current) aria-current="page" @endif
               @class(['inline-flex min-h-11 shrink-0 items-center border-b-2 px-1 text-sm font-semibold', 'border-royal text-royal' => $current, 'border-transparent text-muted hover:text-navy' => ! $current])>{{ __($tab['label']) }}</a>
        @endforeach
    </nav>
@endif
