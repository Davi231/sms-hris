@php use App\Support\Locale\DateText; @endphp
<x-layouts.management :title="__('ats::ats.ui.candidates')" :description="$vacancy->number().' · '.$vacancy->title" :breadcrumbs="[['label' => __('common.nav.management.recruitment')], ['label' => __('ats::ats.ui.title'), 'href' => route('ats.index')], ['label' => $vacancy->number(), 'href' => route('ats.show', $vacancy)], ['label' => __('ats::ats.ui.candidates')]]">
    @include('ats::feedback')
    <form method="GET" action="{{ route('ats.candidates', $vacancy) }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" type="search" icon="magnifying-glass" :label="__('common.ui.search')" :value="$search" /></div>
        <div class="w-56"><x-ui.select name="stage" :label="__('ats::ats.ui.stage')" :placeholder="__('common.ui.all')">
            <option value="new" @selected($stage === 'new')>{{ __('ats::ats.ui.new_stage') }}</option>
            @foreach ($stages as $s)<option value="{{ $s->id }}" @selected($stage === (string) $s->id)>{{ $s->name }}</option>@endforeach
            @foreach (['hired', 'rejected'] as $o)<option value="{{ $o }}" @selected($stage === $o)>{{ __('ats::ats.outcome.'.$o) }}</option>@endforeach
        </x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
    </form>
    <div class="space-y-3">
        @forelse ($rows as $a)
            @php $state = $states->get($a->id); @endphp
            <x-ui.card :padded="false"><div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 text-sm"><h2 class="font-display text-base font-bold break-words">{{ $a->snapshot['name'] }}</h2>
                    <p class="text-muted break-words tabular-nums">{{ $a->reference }} · {{ $a->snapshot['city'] }} · {{ $a->snapshot['last_education'] }} · {{ DateText::date($a->submitted_at) }}</p>
                    <p class="font-semibold">{{ $a->getAttribute('status') === 'withdrawn' ? __('car::car.status.withdrawn') : ($state?->outcome ? __('ats::ats.outcome.'.$state->outcome) : ($state?->stage_name ?? __('ats::ats.ui.new_stage'))) }}</p></div>
                <x-ui.button :href="route('ats.candidate', $a)" variant="secondary" size="sm" icon="arrow-right">{{ __('ats::ats.ui.open') }}</x-ui.button>
            </div></x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="users" :title="$search !== '' || $stage !== '' ? __('common.ui.empty_no_results_title') : __('ats::ats.ui.no_candidates')" :description="__('ats::ats.ui.no_candidates_body')" /></x-ui.card>
        @endforelse
    </div>
</x-layouts.management>
