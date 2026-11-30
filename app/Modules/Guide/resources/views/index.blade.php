{{-- Daftar topik panduan, dikelompokkan menurut menu. Lebar mengikuti layout portal (Employee: 430 px). --}}
@php
    $groupLabel = fn (string $group) => $portal === 'management' && $group !== 'start' ? __('common.nav.management.'.$group) : __('guide::guide.group.'.$group);
@endphp
<x-dynamic-component :component="'layouts.'.$portal" :title="__('guide::guide.ui.title')">
    <p class="mb-4 text-sm text-muted">{{ __('guide::guide.ui.description') }}</p>

    <form method="GET" action="{{ route($prefix.'index') }}" role="search" class="mb-5 flex flex-wrap items-end gap-3">
        <div class="min-w-0 flex-1"><x-ui.input name="q" type="search" :label="__('guide::guide.ui.search')" :value="$term" :placeholder="__('guide::guide.ui.search_placeholder')" maxlength="100" /></div>
        <x-ui.button type="submit" variant="secondary" icon="magnifying-glass">{{ __('guide::guide.ui.search_button') }}</x-ui.button>
        @if ($term !== '')<x-ui.button :href="route($prefix.'index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
    </form>

    @forelse ($groups as $group => $topics)
        <section class="mb-6" aria-labelledby="guide-{{ $group }}">
            <h2 id="guide-{{ $group }}" class="mb-2 font-display text-lg font-bold">{{ $groupLabel($group) }}</h2>
            <ul @class(['grid gap-3', 'sm:grid-cols-2 xl:grid-cols-3' => $portal !== 'employee'])>
                @foreach ($topics as $key => $topic)
                    <li><a href="{{ route($prefix.'show', ['topic' => $key]) }}" class="flex h-full min-h-11 items-start justify-between gap-3 rounded-card bg-white p-4 shadow-soft hover:shadow-raised">
                        <span class="min-w-0"><span class="block font-semibold text-royal break-words">{{ $topic['text']['title'] }}</span><span class="mt-1 block text-sm text-muted break-words">{{ $topic['text']['summary'] }}</span></span>
                        <x-ui.icon name="chevron-right" class="size-5 shrink-0 text-royal" /></a></li>
                @endforeach
            </ul>
        </section>
    @empty
        <x-ui.card><x-ui.empty-state icon="book-open" :title="__('guide::guide.ui.no_results_title')" :description="__('guide::guide.ui.no_results_body')" /></x-ui.card>
    @endforelse
</x-dynamic-component>
