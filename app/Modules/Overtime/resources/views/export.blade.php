@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('ovt::ovt.ui.export_title')" :description="__('ovt::ovt.ui.export_description')"
    :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('ovt::ovt.ui.title'), 'href' => route('ovt.index')], ['label' => __('ovt::ovt.ui.export_title')]]">
    <x-nav.time /><x-nav.overtime />
    @include('ovt::partials_feedback')
    <form method="GET" action="{{ route('ovt.export') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="w-48"><x-ui.input name="from" type="date" :label="__('ovt::ovt.ui.from')" :value="$from" :required="true" /></div>
        <div class="w-48"><x-ui.input name="to" type="date" :label="__('ovt::ovt.ui.to')" :value="$to" :required="true" /></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
    </form>
    @if ($older['count'] > 0)
        <x-ui.alert variant="info" class="mb-4">{{ __('ovt::ovt.ui.older_line', $older) }}</x-ui.alert>
    @endif
    <div class="grid gap-4 xl:grid-cols-2">
        <x-ui.card :title="__('ovt::ovt.ui.pending_title')">
            <p class="text-sm font-semibold" aria-live="polite">{{ __('ovt::ovt.ui.pending_line', ['count' => $count, 'minutes' => $minutes]) }}</p>
            <ul class="mt-2 divide-y divide-line text-sm">
                @foreach ($rows as $r)
                    <li class="flex flex-wrap justify-between gap-2 py-2"><a href="{{ route('ovt.show', $r) }}" class="inline-flex min-h-11 items-center font-semibold text-royal">{{ $r->number() }} · {{ $r->employee->full_name }}</a>
                        <span class="self-center tabular-nums">{{ DateText::date($r->work_date) }} · {{ __('ovt::ovt.ui.minutes', ['count' => $r->verified_minutes]) }}</span></li>
                @endforeach
            </ul>
            @if ($count > $rows->count())<p class="mt-2 text-xs text-muted">{{ __('ovt::ovt.ui.pending_more', ['shown' => $rows->count(), 'count' => $count]) }}</p>@endif
            @if ($count > 0)
                <x-ui.modal-confirm id="overtime-export" class="mt-3" :name="DateText::date($from).' – '.DateText::date($to)" :title="__('ovt::ovt.ui.export_confirm_title')" :impact="__('ovt::ovt.ui.export_impact', ['count' => $count])"
                    :confirm-label="__('ovt::ovt.ui.export')" :action="route('ovt.export.store')" variant="primary" :reason="false" :fields="['key' => (string) Str::uuid(), 'from' => $from, 'to' => $to]">
                    <x-slot:trigger><x-ui.button type="button" icon="arrow-up-tray">{{ __('ovt::ovt.ui.export') }}</x-ui.button></x-slot:trigger>
                </x-ui.modal-confirm>
            @endif
        </x-ui.card>
        <x-ui.card :title="__('ovt::ovt.ui.unfinished_title')" class="xl:order-last xl:col-span-2">
            @if ($unfinishedCount === 0)
                <p class="text-sm text-muted">{{ __('ovt::ovt.ui.unfinished_none') }}</p>
            @else
                <p class="text-sm">{{ __('ovt::ovt.ui.unfinished_body', ['count' => $unfinishedCount]) }}</p>
                <ul class="mt-2 divide-y divide-line text-sm">
                    @foreach ($unfinished as $r)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2"><a href="{{ route('ovt.show', $r) }}" class="inline-flex min-h-11 items-center font-semibold text-royal">{{ $r->number() }} · {{ $r->employee->full_name }}</a>
                            <span class="flex flex-wrap items-center gap-2 tabular-nums">{{ DateText::date($r->work_date) }} @include('ovt::status', ['status' => $r->getAttribute('status')])</span></li>
                    @endforeach
                </ul>
                @if ($unfinishedCount > $unfinished->count())<p class="mt-2 text-xs text-muted">{{ __('ovt::ovt.ui.unfinished_more', ['shown' => $unfinished->count(), 'count' => $unfinishedCount]) }}</p>@endif
            @endif
        </x-ui.card>
        <x-ui.card :title="__('ovt::ovt.ui.batches')">
            @forelse ($batches as $batch)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-3 text-sm last:border-0">
                    <div><p class="font-semibold">{{ __('ovt::ovt.ui.batch', ['id' => $batch->id]) }} · {{ __('ovt::ovt.ui.pending_line', ['count' => $batch->item_count, 'minutes' => $batch->total_minutes]) }}</p>
                        <p class="text-muted tabular-nums">{{ DateText::date($batch->from_date) }} – {{ DateText::date($batch->to_date) }} · {{ DateText::dateTime($batch->created_at) }}</p></div>
                    <x-ui.button :href="route('ovt.export.download', $batch)" variant="secondary" size="sm" icon="arrow-down-tray">{{ __('ovt::ovt.ui.download') }}</x-ui.button>
                </div>
            @empty
                <x-ui.empty-state icon="archive-box" :title="__('ovt::ovt.ui.export_empty')" :description="__('ovt::ovt.ui.export_empty_body')" />
            @endforelse
        </x-ui.card>
    </div>
</x-layouts.management>
