<x-nav.settings />

@php
    $tabs = [
        ['route' => 'rbac.roles', 'label' => 'rbac::rbac.ui.roles', 'can' => 'RBAC.view'],
        ['route' => 'rbac.assignments', 'label' => 'rbac::rbac.ui.assignments', 'can' => 'RBAC.view'],
        ['route' => 'rbac.accounts', 'label' => 'rbac::rbac.ui.accounts', 'can' => 'RBAC.view'],
        ['route' => 'rbac.preview', 'label' => 'rbac::rbac.ui.preview', 'can' => 'RBAC.preview'],
    ];
@endphp

{{-- Sub-navigasi halaman akses. Menyembunyikan tab tanpa izin hanya kosmetik; rute tetap dijaga di server. --}}
<nav aria-label="{{ __('rbac::rbac.ui.access') }}" class="mb-5 flex gap-1 overflow-x-auto">
    @foreach ($tabs as $tab)
        @access($tab['can'])
            <a href="{{ route($tab['route']) }}" @if (request()->routeIs($tab['route'].'*')) aria-current="page" @endif
               @class([
                   'inline-flex min-h-11 shrink-0 items-center rounded-pill px-4 text-sm font-semibold',
                   'bg-royal text-white' => request()->routeIs($tab['route'].'*'),
                   'bg-light text-royal hover:bg-line' => ! request()->routeIs($tab['route'].'*'),
               ])>{{ __($tab['label']) }}</a>
        @endaccess
    @endforeach
</nav>
