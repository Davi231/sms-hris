@php use App\Modules\Billing\Models\Invoice; use App\Support\Locale\DateText; use Illuminate\Support\Number; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('bil::bil.ui.title')" :description="__('bil::bil.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('bil::bil.ui.title'), 'href' => route('bil.index')]]">
    @include('bil::feedback')
    <form method="GET" action="{{ route('bil.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="w-64"><x-ui.select name="project" :label="__('bil::bil.ui.project')" :placeholder="__('common.ui.all')">@foreach ($projects as $p)<option value="{{ $p->id }}" @selected($project === $p->id)>{{ $p->code }} · {{ $p->name }}</option>@endforeach</x-ui.select></div>
        <div class="w-48"><x-ui.select name="status" :label="__('bil::bil.ui.status')" :placeholder="__('common.ui.all')">@foreach (Invoice::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('bil::bil.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        <x-ui.button :href="route('bil.index')" variant="secondary">{{ __('common.ui.reset_filters') }}</x-ui.button>
    </form>
    <div class="mb-3 flex justify-end"><x-ui.button :href="route('bil.rates')" variant="secondary" icon="calculator">{{ __('bil::bil.ui.rates') }}</x-ui.button></div>
    <div class="space-y-3">
        @forelse ($rows as $i)
            <x-ui.card :padded="false"><div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"><div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-all">{{ $i->label() }}</h2>@include('bil::status', ['status' => $i->getAttribute('status')])</div>
                <p class="text-muted break-words">{{ $i->project->client->name }} · {{ $i->project->name }}</p><p class="tabular-nums">{{ DateText::date($i->period_start) }} – {{ DateText::date($i->period_end) }} · <span class="font-semibold">{{ $i->getAttribute('status') === 'draft' ? __('common.ui.unavailable') : Number::currency($i->total, 'IDR', precision: 0) }}</span></p></div>
                <x-ui.button :href="route('bil.show', $i)" variant="secondary" size="sm" icon="arrow-right">{{ __('bil::bil.ui.open') }}</x-ui.button></div></x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="document-currency-dollar" :title="$status !== '' || $project ? __('common.ui.empty_no_results_title') : __('bil::bil.ui.empty_title')" :description="__('bil::bil.ui.empty_body')" /></x-ui.card>
        @endforelse
        {{ $rows->links() }}
        @if ($manageable->isNotEmpty())
            <x-ui.card :title="__('bil::bil.ui.new')"><form method="POST" action="{{ route('bil.store') }}" class="grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.select name="project_id" :id="'new-project'" :label="__('bil::bil.ui.project')">@foreach ($manageable as $p)<option value="{{ $p->id }}">{{ $p->code }} · {{ $p->name }}</option>@endforeach</x-ui.select>
                <x-ui.input name="month" type="month" :label="__('bil::bil.ui.month')" :required="true" />
                <div class="self-end"><x-ui.button type="submit" icon="plus">{{ __('bil::bil.ui.create') }}</x-ui.button></div></form></x-ui.card>
        @endif
    </div>
</x-layouts.management>
