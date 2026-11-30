@php
    use App\Support\Scope\Access;
    use Illuminate\Support\Facades\Route;

    // Tab antar-halaman satu menu. Hanya kosmetik: setiap rute tetap dijaga di server.
    $tabs = collect(config('navigation.management'))->firstWhere('key', 'hr_administration')['routes'] ?? [];
    $tabs = array_values(array_filter($tabs, fn ($t) => Route::has($t[0]) && collect($t[1])->contains(fn ($p) => Access::allows($p))));
@endphp

@if (count($tabs) > 1)
    <nav aria-label="{{ __('common.nav.management.hr_administration') }}" class="mb-4 flex gap-4 overflow-x-auto border-b border-line">
        @foreach ($tabs as [$route])
            @php $current = request()->routeIs(str($route)->before('.').'.*'); @endphp
            <a href="{{ route($route) }}" @if ($current) aria-current="page" @endif
               @class(['inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center border-b-2 px-1 text-sm font-semibold', 'border-royal text-royal' => $current, 'border-transparent text-muted hover:text-navy' => ! $current])>{{ __('common.module_tabs.'.str($route)->before('.')) }}</a>
        @endforeach
    </nav>
@endif
