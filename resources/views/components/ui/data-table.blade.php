@props([
    'columns',                 // [['key' => 'name', 'label' => '...', 'sortable' => true, 'render' => fn ($row) => ...], ...]
    'rows',                    // LengthAwarePaginator (appends(request()->query()) oleh pemanggil)
    'caption',                 // nama tabel untuk pembaca layar
    'search' => null,          // nilai pencarian saat ini
    'sort' => null,
    'direction' => 'asc',
    'activeFilters' => 0,      // jumlah filter aktif di luar pencarian
    'loading' => false,
    'error' => null,
    'errorReference' => null,
    'searchable' => true,      // false: tanpa kotak pencarian (mis. log tanpa kolom teks)
])

@php
    $filtered = filled($search) || $activeFilters > 0;
    $resetUrl = url()->current();
    $total = $rows->total();
@endphp

{{-- Tabel data: pencarian, filter, sort, paginasi, jumlah hasil, reset. Berbasis GET (tanpa JS). --}}
<div {{ $attributes->class('rounded-card bg-white shadow-soft') }}>
    <form method="GET" action="{{ $resetUrl }}" role="search" aria-label="{{ __('common.ui.search') }}: {{ $caption }}" class="flex flex-wrap items-end gap-3 border-b border-line p-4">
        @if ($sort) <input type="hidden" name="sort" value="{{ $sort }}"><input type="hidden" name="direction" value="{{ $direction }}"> @endif
        @if ($searchable)
        <div class="min-w-48 flex-1">
            <x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass"
                        :placeholder="__('common.ui.search_placeholder')" type="search" />
        </div>
        @endif
        @isset($filters)
            {{ $filters }}
        @endisset
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
            @if ($filtered)
                <x-ui.button :href="$resetUrl" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>
            @endif
        </div>
    </form>

    <div role="region" tabindex="0" aria-label="{{ $caption }}" @if ($loading) aria-busy="true" @endif class="overflow-x-auto">
        @if ($error)
            <div class="p-4"><x-ui.alert :reference="$errorReference" :title="__('common.ui.error_title')">{{ $error }}</x-ui.alert></div>
        @elseif ($loading)
            <table class="w-full text-left text-sm" aria-hidden="true">
                <tbody>
                    @foreach (range(1, 5) as $i)
                        <tr class="border-b border-line last:border-0">
                            @foreach ($columns as $col)
                                <td class="px-4 py-3.5"><span class="block h-4 w-full max-w-40 animate-pulse rounded-pill bg-light"></span></td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="sr-only" role="status">{{ __('common.ui.loading') }}</p>
        @elseif ($total === 0)
            <x-ui.empty-state :variant="$filtered ? 'no-results' : 'no-data'">
                @if ($filtered)
                    <x-ui.button :href="$resetUrl" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>
                @elseif (isset($emptyAction))
                    {{ $emptyAction }}
                @endif
            </x-ui.empty-state>
        @else
            <table class="w-full text-left text-sm">
                <caption class="sr-only">{{ $caption }}</caption>
                <thead>
                    <tr class="border-b border-line bg-surface text-muted">
                        @foreach ($columns as $col)
                            @php
                                $sortable = ! empty($col['sortable']);
                                $isSorted = $sort === $col['key'];
                                $next = ($isSorted && $direction === 'asc') ? 'desc' : 'asc';
                            @endphp
                            <th scope="col" class="whitespace-nowrap px-3 py-3 font-semibold sm:px-4"
                                @if ($sortable) aria-sort="{{ $isSorted ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}" @endif>
                                @if ($sortable)
                                    <a href="{{ request()->fullUrlWithQuery(['sort' => $col['key'], 'direction' => $next, 'page' => null]) }}"
                                       class="-mx-2 inline-flex min-h-11 items-center gap-1 rounded-control px-2 text-navy hover:bg-light">
                                        {{ $col['label'] }}
                                        <x-ui.icon :name="$isSorted ? ($direction === 'asc' ? 'chevron-up' : 'chevron-down') : 'chevron-up-down'" class="size-4" />
                                        <span class="sr-only">{{ __('common.ui.sort_by', ['column' => $col['label']]) }}</span>
                                    </a>
                                @else
                                    {{ $col['label'] }}
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr class="border-b border-line last:border-0 hover:bg-surface">
                            @foreach ($columns as $col)
                                @php $cell = isset($col['render']) ? $col['render']($row) : data_get($row, $col['key']); @endphp
                                <td class="px-3 py-3 align-middle sm:px-4">
                                    @if ($cell === null || $cell === '')
                                        <span class="text-muted">{{ __('common.ui.unavailable') }}</span>
                                    @else
                                        {{ $cell }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line p-4 text-sm">
        <p aria-live="polite" class="text-muted tabular-nums">
            @if ($total === 0)
                {{ __('common.ui.results_none') }}
            @else
                {{ __('common.ui.showing', ['from' => $rows->firstItem(), 'to' => $rows->lastItem(), 'total' => $total]) }}
            @endif
        </p>
        @if ($rows->hasPages())
            <nav aria-label="{{ __('common.ui.pagination') }}" class="flex items-center gap-2">
                <x-ui.button :href="$rows->previousPageUrl()" :disabled="$rows->onFirstPage()" variant="secondary" size="sm" icon="chevron-left">{{ __('common.ui.previous') }}</x-ui.button>
                <span class="px-1 tabular-nums text-muted">{{ __('common.ui.page_of', ['page' => $rows->currentPage(), 'last' => $rows->lastPage()]) }}</span>
                <x-ui.button :href="$rows->nextPageUrl()" :disabled="! $rows->hasMorePages()" variant="secondary" size="sm">{{ __('common.ui.next') }}<x-ui.icon name="chevron-right" class="size-4" /></x-ui.button>
            </nav>
        @endif
    </div>
</div>
