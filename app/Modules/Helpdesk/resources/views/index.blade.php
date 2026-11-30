@php use App\Modules\Helpdesk\Models\Ticket; use App\Modules\Helpdesk\TicketAccess; use App\Support\Locale\DateText; @endphp
<x-layouts.management :title="__('hlp::hlp.ui.title')" :description="__('hlp::hlp.ui.description')" :breadcrumbs="[['label' => __('hlp::hlp.ui.title'), 'href' => route('hlp.index')]]">
    @include('hlp::feedback')
    <form method="GET" action="{{ route('hlp.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" type="search" icon="magnifying-glass" :label="__('common.ui.search')" :value="$filters['search']" /></div>
        <div class="w-44"><x-ui.select name="queue" :label="__('hlp::hlp.ui.queue')" :placeholder="__('common.ui.all')">@foreach (array_keys(TicketAccess::QUEUES) as $q)<option value="{{ $q }}" @selected($filters['queue'] === $q)>{{ __('hlp::hlp.queue.'.$q) }}</option>@endforeach</x-ui.select></div>
        <div class="w-44"><x-ui.select name="status" :label="__('hlp::hlp.ui.status')" :placeholder="__('common.ui.all')">@foreach (Ticket::STATUSES as $s)<option value="{{ $s }}" @selected($filters['status'] === $s)>{{ __('hlp::hlp.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <div class="min-h-11 self-center"><x-ui.checkbox name="overdue" value="1" :checked="$filters['overdue']" :label="__('hlp::hlp.ui.overdue_only', ['count' => $overdue])" /></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        <x-ui.button :href="route('hlp.index')" variant="secondary">{{ __('common.ui.reset_filters') }}</x-ui.button>
    </form>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted">{{ __('hlp::hlp.ui.result_count', ['count' => $rows->total()]) }}</p>
        <div class="flex flex-wrap gap-2">
            @if ($canExport)<x-ui.button :href="route('hlp.export', request()->query())" variant="secondary" icon="arrow-down-tray">{{ __('hlp::hlp.ui.export') }}</x-ui.button>@endif
            @if ($canConfigure)<x-ui.button :href="route('hlp.categories')" variant="secondary" icon="cog-6-tooth">{{ __('hlp::hlp.ui.categories') }}</x-ui.button>@endif
        </div>
    </div>
    <div class="space-y-3">
        @forelse ($rows as $t)
            <x-ui.card :padded="false"><div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $t->subject }}</h2>@include('hlp::status', ['status' => $t->status])
                    @if ($t->isOverdue())<x-ui.status-chip status="rejected" :label="__('hlp::hlp.ui.overdue')" />@endif
                    @if ($t->fallback)<x-ui.status-chip status="pending" :label="__('hlp::hlp.ui.fallback')" />@endif</div>
                    <p class="text-muted break-words tabular-nums">{{ $t->number }} · {{ $t->category->name }} · {{ __('hlp::hlp.queue.'.$t->queue) }}</p>
                    <p class="text-muted break-words">{{ $t->employee->full_name }} · {{ __('hlp::hlp.priority.'.$t->priority) }} · {{ $t->assignee?->name ?? __('hlp::hlp.ui.unassigned') }}</p>
                    <p class="text-muted tabular-nums">{{ __('hlp::hlp.ui.resolve_due') }}: {{ $t->resolve_due_at ? DateText::dateTime($t->resolve_due_at) : __('hlp::hlp.ui.no_sla') }}</p></div>
                <x-ui.button :href="route('hlp.show', $t)" variant="secondary" size="sm" icon="arrow-right">{{ __('hlp::hlp.ui.open') }}</x-ui.button></div></x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="lifebuoy" :title="$filters['search'] !== '' || $filters['status'] !== '' || $filters['queue'] !== '' || $filters['overdue'] ? __('common.ui.empty_no_results_title') : __('hlp::hlp.ui.empty_title')" :description="__('hlp::hlp.ui.empty_body')" /></x-ui.card>
        @endforelse
        {{ $rows->links() }}
    </div>
</x-layouts.management>
