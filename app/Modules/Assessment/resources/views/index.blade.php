@php use App\Modules\Assessment\ScoreMath; @endphp
<x-layouts.management :title="__('asm::asm.ui.title')" :description="__('asm::asm.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.recruitment')], ['label' => __('asm::asm.ui.title')]]">
    <x-nav.recruitment />
    @include('asm::feedback')
    <div class="mb-3 flex justify-end"><x-ui.button :href="route('asm.templates')" variant="secondary" icon="document-text">{{ __('asm::asm.ui.templates') }}</x-ui.button></div>
    <div class="space-y-3">
        @forelse ($rows as $a)
            <x-ui.card :padded="false"><div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $a->application->snapshot['name'] }}</h2>@include('asm::status', ['status' => $a->getAttribute('status')])</div>
                    <p class="text-muted break-words">{{ $a->application->vacancy->title }} · {{ $a->template->name }} · {{ $a->evaluator->name }}</p>
                    <p class="tabular-nums">{{ __('asm::asm.ui.total') }}: <strong>{{ $a->total === null ? __('asm::asm.ui.incomplete') : $a->total }}</strong></p></div>
                <div class="flex shrink-0 gap-2"><x-ui.button :href="route('asm.compare', $a->application->vacancy_id)" variant="secondary" size="sm">{{ __('asm::asm.ui.compare') }}</x-ui.button><x-ui.button :href="route('asm.show', $a)" variant="secondary" size="sm" icon="arrow-right">{{ __('asm::asm.ui.open') }}</x-ui.button></div>
            </div></x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="clipboard-document-check" :title="__('asm::asm.ui.empty_title')" :description="__('asm::asm.ui.empty_body')" /></x-ui.card>
        @endforelse
    </div>
</x-layouts.management>
