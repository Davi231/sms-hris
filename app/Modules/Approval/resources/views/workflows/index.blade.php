@php
    use Illuminate\Support\Str;
    use App\Support\Scope\Access;
    $tone = ['draft' => 'new', 'active' => 'approved', 'retired' => 'rejected'];
@endphp
<x-layouts.management :title="__('apr::apr.ui.workflows')" :description="__('apr::apr.ui.workflows_description')"
                      :breadcrumbs="[['label' => __('common.settings.title')], ['label' => __('apr::apr.ui.workflows')]]">
    <x-nav.settings />
    @include('apr::partials.feedback')

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" action="{{ route('approvals.workflows') }}" class="flex items-end gap-2">
            <div class="w-56">
                <x-ui.select name="type" :label="__('apr::apr.ui.type')" :placeholder="__('common.ui.all')">
                    @foreach ($types as $key => $label)<option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>@endforeach
                </x-ui.select>
            </div>
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        </form>
        @access('APR.configure')
            <x-ui.button :href="route('approvals.workflows.create')" icon="plus">{{ __('apr::apr.ui.new_draft') }}</x-ui.button>
        @endaccess
    </div>

    <div class="space-y-3">
        @forelse ($rows as $w)
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="min-w-0 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-display text-base font-bold break-words">{{ $w->name }}</h2>
                            <x-ui.status-chip :status="$tone[$w->status]" :label="__('apr::apr.ui.state.'.$w->status)" />
                            <span class="text-xs text-muted tabular-nums">{{ __('apr::apr.ui.version_short', ['v' => $w->version]) }}</span>
                        </div>
                        <p class="mt-0.5 text-muted">{{ app(\App\Modules\Approval\ApprovalTypes::class)->label($w->transaction_type) }} · {{ __('apr::apr.ui.scope') }}: {{ $w->scope_key }}
                            · {{ __('apr::apr.ui.effective') }}: <span class="tabular-nums">{{ \App\Support\Locale\DateText::date($w->effective_from) ?? '–' }} – {{ \App\Support\Locale\DateText::date($w->effective_to) ?? '…' }}</span></p>
                        <p class="mt-1 text-muted">{{ $w->steps->groupBy('position')->map(fn ($g) => $g->pluck('name')->implode(' + '))->implode(' → ') }}</p>
                    </div>
                    @if ($w->status === 'draft')
                        <div class="flex flex-wrap items-center gap-2">
                            @access('APR.configure')
                                <x-ui.button :href="route('approvals.workflows.edit', $w)" variant="secondary" size="sm" icon="pencil-square">{{ __('apr::apr.ui.edit') }}</x-ui.button>
                            @endaccess
                            @access('APR.publish')
                                <x-ui.modal-confirm :id="'apr-activate-'.$w->id" :name="$w->name.' · '.__('apr::apr.ui.version_short', ['v' => $w->version])" :title="__('apr::apr.ui.activate_title')"
                                                    :impact="__('apr::apr.ui.activate_impact')" :confirm-label="__('apr::apr.ui.activate')" :action="route('approvals.workflows.activate', $w)" variant="primary" :reason="false"
                                                    :fields="['key' => (string) Str::uuid()]">
                                    <x-slot:trigger><x-ui.button type="button" size="sm" icon="check">{{ __('apr::apr.ui.activate') }}</x-ui.button></x-slot:trigger>
                                </x-ui.modal-confirm>
                            @endaccess
                        </div>
                    @endif
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="clipboard-document-check" :title="$type !== '' ? __('common.ui.empty_no_results_title') : __('common.ui.empty_no_data_title')"
                :description="$type !== '' ? __('common.ui.empty_no_results_body') : ($types->isEmpty() ? __('apr::apr.ui.no_types') : __('common.ui.empty_no_data_body'))" /></x-ui.card>
        @endforelse
    </div>

    @if ($rows->hasPages())
        <div class="mt-4 flex items-center justify-between text-sm">
            <x-ui.button :href="$rows->previousPageUrl()" :disabled="$rows->onFirstPage()" variant="secondary" size="sm" icon="chevron-left">{{ __('common.ui.previous') }}</x-ui.button>
            <span class="tabular-nums text-muted">{{ __('common.ui.page_of', ['page' => $rows->currentPage(), 'last' => $rows->lastPage()]) }}</span>
            <x-ui.button :href="$rows->nextPageUrl()" :disabled="! $rows->hasMorePages()" variant="secondary" size="sm">{{ __('common.ui.next') }}</x-ui.button>
        </div>
    @endif
</x-layouts.management>
