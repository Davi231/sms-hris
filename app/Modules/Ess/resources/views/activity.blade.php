@php use App\Support\Locale\DateText; @endphp
<x-layouts.employee :title="__('ess::ess.ui.activity_title')">
    {{-- Panduan selalu tersedia, juga bila akun belum terhubung ke data karyawan. --}}
    <a href="{{ route('guide.employee.index') }}" class="mb-4 flex min-h-11 items-center justify-between gap-2 rounded-card bg-white p-4 text-sm font-semibold text-royal shadow-soft">
        <span class="flex items-center gap-2"><x-ui.icon name="book-open" class="size-5" />{{ __('ess::ess.link.guide') }}</span><x-ui.icon name="chevron-right" class="size-5" /></a>
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('common.home.unlinked_title')" :description="__('common.home.unlinked_body')" /></x-ui.card>
    @else
        <ul class="mb-4 space-y-2">
            @foreach ($links as $link)
                <li><a href="{{ $link['href'] }}" class="flex min-h-11 items-center justify-between gap-2 rounded-card bg-white p-4 text-sm font-semibold text-royal shadow-soft">
                    <span class="flex items-center gap-2"><x-ui.icon :name="$link['icon']" class="size-5" />{{ __('ess::ess.link.'.$link['key']) }}</span><x-ui.icon name="chevron-right" class="size-5" /></a></li>
            @endforeach
        </ul>
        @forelse ($sections as $section)
            <section class="mb-5" aria-labelledby="activity-{{ $section['key'] }}">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h2 id="activity-{{ $section['key'] }}" class="font-display text-lg font-bold">{{ __('ess::ess.section.'.$section['key']) }}</h2>
                    @if ($section['href'])<a href="{{ $section['href'] }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-royal">{{ __('common.home.see_all') }}</a>@endif
                </div>
                <ul class="space-y-2">
                    @forelse ($section['items'] as $item)
                        <li><a href="{{ $item['href'] }}" class="flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft">
                            <span class="min-w-0"><span class="block font-semibold break-words">{{ $item['title'] }}</span><span class="text-muted tabular-nums">{{ DateText::date($item['date']) }}</span></span>
                            @include($item['partial'], $item['data'])</a></li>
                    @empty
                        <li class="rounded-card bg-white p-4 text-sm text-muted shadow-soft">{{ __('ess::ess.ui.section_empty') }}</li>
                    @endforelse
                </ul>
            </section>
        @empty
            <x-ui.card><x-ui.empty-state icon="bolt" :title="__('ess::ess.ui.nothing_title')" :description="__('ess::ess.ui.nothing_body')" /></x-ui.card>
        @endforelse
    @endif
</x-layouts.employee>
