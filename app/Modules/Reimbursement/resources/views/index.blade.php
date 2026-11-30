@php use App\Modules\Reimbursement\Models\ReimbursementClaim; use App\Support\Locale\DateText; use Illuminate\Support\Number; @endphp
<x-layouts.management :title="__('rei::rei.ui.title')" :description="__('rei::rei.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.compensation')], ['label' => __('rei::rei.ui.title'), 'href' => route('rei.index')]]">
    <x-nav.compensation />
    @include('rei::feedback')
    <form method="GET" action="{{ route('rei.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" type="search" icon="magnifying-glass" :label="__('common.ui.search')" :value="$search" /></div>
        <div class="w-52"><x-ui.select name="status" :label="__('rei::rei.ui.status')" :placeholder="__('common.ui.all')">@foreach (ReimbursementClaim::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('rei::rei.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        <x-ui.button :href="route('rei.index')" variant="secondary">{{ __('common.ui.reset_filters') }}</x-ui.button>
    </form>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><p class="text-sm text-muted">{{ __('rei::rei.ui.result_count', ['count' => $rows->total()]) }}</p>
        @if ($canConfigure)<x-ui.button :href="route('rei.categories')" variant="secondary" icon="cog-6-tooth">{{ __('rei::rei.ui.categories') }}</x-ui.button>@endif</div>
    <div class="space-y-3">
        @forelse ($rows as $c)
            <x-ui.card :padded="false"><div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $c->employee->full_name }}</h2>@include('rei::status', ['status' => $c->getAttribute('status')])
                    @if ($c->flags)<x-ui.status-chip status="rejected" :label="__('rei::rei.ui.flagged')" />@endif</div>
                    <p class="text-muted break-words tabular-nums">{{ $c->number() }} · {{ $c->category->name }} · {{ DateText::date($c->expense_date) }}</p><p class="font-semibold tabular-nums">{{ Number::currency($c->amount, 'IDR', precision: 0) }}</p></div>
                <x-ui.button :href="route('rei.show', $c)" variant="secondary" size="sm" icon="arrow-right">{{ __('rei::rei.ui.open') }}</x-ui.button></div></x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="receipt-percent" :title="$search !== '' || $status !== '' ? __('common.ui.empty_no_results_title') : __('rei::rei.ui.empty_title')" :description="__('rei::rei.ui.empty_body')" /></x-ui.card>
        @endforelse
        {{ $rows->links() }}
    </div>
</x-layouts.management>
