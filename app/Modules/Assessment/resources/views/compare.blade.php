<x-layouts.management :title="__('asm::asm.ui.compare')" :description="$vacancy->number().' · '.$vacancy->title" :breadcrumbs="[['label' => __('common.nav.management.recruitment')], ['label' => __('asm::asm.ui.title'), 'href' => route('asm.index')], ['label' => __('asm::asm.ui.compare')]]">
    @forelse ($groups as $rows)
        <x-ui.card class="mb-4" :title="$rows->first()->template->name">
            <ul>@foreach ($rows->sortByDesc('total') as $a)
                <li class="border-b border-line py-3 text-sm last:border-0"><div class="flex flex-wrap justify-between gap-2"><strong class="break-words">{{ $a->application->snapshot['name'] }}</strong><span class="tabular-nums">{{ __('asm::asm.ui.total') }}: <strong>{{ $a->total }}</strong> · {{ $a->recommendation ? __('asm::asm.recommendation.'.$a->recommendation) : '' }}</span></div>
                    <p class="text-muted break-words tabular-nums">@foreach ($a->template->criteria($a->template_version)->get() as $c){{ $c->name }}: {{ $a->scores[$c->id] ?? '–' }}/{{ $c->max_score }}@if (! $loop->last) · @endif @endforeach — {{ $a->evaluator->name }}</p></li>
            @endforeach</ul>
        </x-ui.card>
    @empty
        <x-ui.card><x-ui.empty-state icon="chart-bar" :title="__('asm::asm.ui.compare_empty')" :description="__('asm::asm.ui.compare_empty_body')" /></x-ui.card>
    @endforelse
</x-layouts.management>
