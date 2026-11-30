<x-layouts.employee :title="__('ess::ess.ui.documents_title')">
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('common.home.unlinked_title')" :description="__('common.home.unlinked_body')" /></x-ui.card>
    @else
        @forelse ($sections as $section)
            <section class="mb-5" aria-labelledby="documents-{{ $section['key'] }}">
                <h2 id="documents-{{ $section['key'] }}" class="mb-2 font-display text-lg font-bold">{{ __('ess::ess.document.'.$section['key']) }}</h2>
                <ul class="space-y-2">
                    @forelse ($section['items'] as $item)
                        <li>
                            <{{ $item['href'] ? 'a' : 'div' }} @if ($item['href']) href="{{ $item['href'] }}" @endif class="flex min-h-11 items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft">
                                <span class="min-w-0"><span class="block font-semibold break-words">{{ $item['title'] }}</span>@if ($item['note'])<span class="text-muted break-all">{{ $item['note'] }}</span>@endif</span>
                                @if ($item['href'])<x-ui.icon name="chevron-right" class="size-5 shrink-0" />@else<span class="text-xs text-muted">{{ __('ess::ess.ui.not_downloadable') }}</span>@endif
                            </{{ $item['href'] ? 'a' : 'div' }}>
                        </li>
                    @empty
                        <li class="rounded-card bg-white p-4 text-sm text-muted shadow-soft">{{ __('ess::ess.ui.document_empty') }}</li>
                    @endforelse
                </ul>
            </section>
        @empty
            <x-ui.card><x-ui.empty-state icon="folder-open" :title="__('ess::ess.ui.nothing_title')" :description="__('ess::ess.ui.nothing_body')" /></x-ui.card>
        @endforelse
    @endif
</x-layouts.employee>
