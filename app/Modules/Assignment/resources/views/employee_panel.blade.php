{{-- ASN-004 pada detail karyawan: penempatan yang boleh dilihat, dapat disaring per tanggal. --}}
<x-ui.card :title="__('asn::asn.ui.tab')">
    <form method="GET" action="{{ route('emp.show', $employee) }}" class="mb-3 flex flex-wrap items-end gap-3">
        <input type="hidden" name="tab" value="placements">
        <div class="w-48"><x-ui.input name="on" type="date" :label="__('asn::asn.ui.on_date')" :value="$on" /></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        @if ($on !== '')<x-ui.button :href="route('emp.show', [$employee, 'tab' => 'placements'])" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
    </form>
    @forelse ($rows as $a)
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-3 text-sm last:border-0 last:pb-0">
            <div class="min-w-0">
                <p class="flex flex-wrap items-center gap-2"><strong class="break-words">{{ $a->project->name }}</strong> @include('asn::status', ['status' => $a->statusOn()])</p>
                <p class="break-words">{{ $a->site->name }} · {{ $positions->get($a->position_id, '–') }}</p>
                <p class="text-xs text-muted tabular-nums">{{ \App\Support\Locale\DateText::date($a->start_date) }} – {{ \App\Support\Locale\DateText::date($a->end_date) }} {{ $a->site->timezoneLabel() }}</p>
            </div>
            <x-ui.button :href="route('asn.show', $a)" variant="secondary" size="sm" icon="arrow-right">{{ __('asn::asn.ui.open') }}</x-ui.button>
        </div>
    @empty
        <x-ui.empty-state icon="user-group" :title="$on !== '' ? __('common.ui.empty_no_results_title') : __('asn::asn.ui.empty_title')" :description="$on !== '' ? __('common.ui.empty_no_results_body') : __('asn::asn.ui.empty_body')" />
    @endforelse
</x-ui.card>
