@php
    use Illuminate\Support\Str;
    $filtered = $search !== '' || $status !== '';
@endphp
<x-layouts.management :title="__('cli::cli.ui.title')" :description="__('cli::cli.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('cli::cli.ui.title')]]">
    <x-nav.clients />
    @include('cli::partials_feedback')

    <form method="GET" action="{{ route('cli.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('cli::cli.ui.search_placeholder')" /></div>
        <div class="w-44">
            <x-ui.select name="status" :label="__('cli::cli.ui.status')" :placeholder="__('common.ui.all')">
                @foreach (['draft', 'active', 'inactive'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('cli::cli.status.'.$s) }}</option>@endforeach
            </x-ui.select>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
            @if ($filtered)<x-ui.button :href="route('cli.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
        </div>
    </form>

    <p class="mb-3 text-sm text-muted" aria-live="polite">{{ __('cli::cli.ui.results', ['count' => $rows->total()]) }}</p>

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            @forelse ($rows as $c)
                @php $pic = $c->primaryContact(); @endphp
                <x-ui.card :padded="false">
                    <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-display text-base font-bold break-words">{{ $c->name }}</h2>
                                @include('cli::status', ['status' => $c->status])
                            </div>
                            <p class="mt-0.5 text-muted"><code class="text-xs">{{ $c->code }}</code> · {{ __('cli::cli.ui.pic') }}: {{ $pic?->name ?? '–' }}@if ($pic?->phone) · {{ $pic->phone }}@endif</p>
                            <p class="mt-0.5 text-xs text-muted">{{ __('cli::cli.ui.projects_active') }}: <span class="tabular-nums">{{ $c->projects_active ?? __('cli::cli.ui.not_available') }}</span></p>
                        </div>
                        <x-ui.button :href="route('cli.show', $c)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('cli::cli.ui.open') }}</x-ui.button>
                    </div>
                </x-ui.card>
            @empty
                <x-ui.card>
                    <x-ui.empty-state icon="building-office-2" :title="$filtered ? __('common.ui.empty_no_results_title') : __('cli::cli.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('cli::cli.ui.empty_body')" />
                </x-ui.card>
            @endforelse

            @if ($rows->hasPages())
                <div class="flex items-center justify-between text-sm">
                    <x-ui.button :href="$rows->previousPageUrl()" :disabled="$rows->onFirstPage()" variant="secondary" size="sm" icon="chevron-left">{{ __('common.ui.previous') }}</x-ui.button>
                    <span class="tabular-nums text-muted">{{ __('common.ui.page_of', ['page' => $rows->currentPage(), 'last' => $rows->lastPage()]) }}</span>
                    <x-ui.button :href="$rows->nextPageUrl()" :disabled="! $rows->hasMorePages()" variant="secondary" size="sm">{{ __('common.ui.next') }}</x-ui.button>
                </div>
            @endif
        </div>

        <div class="space-y-4 xl:self-start">
            @if ($canManage)
                <x-ui.card :title="__('cli::cli.ui.add')">
                    <form method="POST" action="{{ route('cli.store') }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="code" :label="__('cli::cli.ui.code')" :value="old('code')" :required="true" :hint="__('cli::cli.ui.code_hint')" />
                        <x-ui.input name="name" :label="__('cli::cli.ui.name')" :value="old('name')" :required="true" />
                        <x-ui.input name="address" :label="__('cli::cli.ui.address')" :value="old('address')" />
                        <x-ui.button type="submit" icon="plus">{{ __('cli::cli.ui.save_draft') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
            <x-ui.card><p class="text-sm text-muted">{{ __('cli::cli.ui.rule_note') }}</p></x-ui.card>
        </div>
    </div>
</x-layouts.management>
