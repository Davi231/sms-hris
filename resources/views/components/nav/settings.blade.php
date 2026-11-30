@php
    use App\Support\Scope\Access;
    use Illuminate\Support\Facades\Route;

    // Pengalih bagian Pengaturan. Hanya kosmetik: setiap rute tetap dijaga di server.
    $tabs = [
        ['route' => 'cfg.index', 'active' => 'cfg.*', 'label' => 'common.settings.config', 'can' => ['CFG.view', 'CFG.configure', 'CFG.publish']],
        ['route' => 'rbac.roles', 'active' => 'rbac.*', 'label' => 'common.settings.access', 'can' => ['RBAC.view', 'RBAC.preview']],
        ['route' => 'approvals.workflows', 'active' => 'approvals.workflows*', 'label' => 'common.settings.workflows', 'can' => ['APR.configure', 'APR.publish']],
        ['route' => 'ntf.log', 'active' => 'ntf.*', 'label' => 'common.settings.notifications', 'can' => ['NTF.view_log', 'NTF.retry']],
        ['route' => 'audit.index', 'active' => 'audit.*', 'label' => 'common.settings.audit', 'can' => ['AUD.view', 'AUD.review', 'AUD.security_log']],
    ];
    $tabs = array_values(array_filter($tabs, fn ($t) => Route::has($t['route']) && collect($t['can'])->contains(fn ($p) => Access::allows($p))));
@endphp

@if (count($tabs) > 1)
    <nav aria-label="{{ __('common.settings.title') }}" class="mb-4 flex gap-4 overflow-x-auto border-b border-line">
        @foreach ($tabs as $tab)
            @php $current = request()->routeIs($tab['active']); @endphp
            <a href="{{ route($tab['route']) }}" @if ($current) aria-current="page" @endif
               @class(['inline-flex min-h-11 shrink-0 items-center border-b-2 px-1 text-sm font-semibold', 'border-royal text-royal' => $current, 'border-transparent text-muted hover:text-navy' => ! $current])>{{ __($tab['label']) }}</a>
        @endforeach
    </nav>
@endif
