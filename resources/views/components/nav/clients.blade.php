@php
    use App\Support\Scope\Access;
    use Illuminate\Support\Facades\Route;

    // Pengalih bagian Klien, Proyek, Site, Penempatan & Kebutuhan Tenaga. Hanya kosmetik: setiap rute tetap dijaga di server.
    $tabs = [
        ['route' => 'cli.index', 'active' => 'cli.*', 'label' => 'common.clients.clients', 'can' => 'CLI.view'],
        ['route' => 'pro.index', 'active' => 'pro.*', 'label' => 'common.clients.projects', 'can' => 'PRO.view'],
        ['route' => 'site.index', 'active' => 'site.*', 'label' => 'common.clients.sites', 'can' => 'SITE.view'],
        ['route' => 'asn.index', 'active' => 'asn.*', 'label' => 'common.clients.placements', 'can' => 'ASN.view'],
        ['route' => 'man.index', 'active' => 'man.*', 'label' => 'common.clients.manpower', 'can' => 'MAN.view'],
    ];
    $tabs = array_values(array_filter($tabs, fn ($t) => Route::has($t['route']) && Access::allows($t['can'])));
@endphp

@if (count($tabs) > 1)
    <nav aria-label="{{ __('common.nav.management.clients_projects') }}" class="mb-4 flex gap-4 overflow-x-auto border-b border-line">
        @foreach ($tabs as $tab)
            @php $current = request()->routeIs($tab['active']); @endphp
            <a href="{{ route($tab['route']) }}" @if ($current) aria-current="page" @endif
               @class(['inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center border-b-2 px-1 text-sm font-semibold', 'border-royal text-royal' => $current, 'border-transparent text-muted hover:text-navy' => ! $current])>{{ __($tab['label']) }}</a>
        @endforeach
    </nav>
@endif
