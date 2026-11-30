@php use App\Support\Locale\DateText; @endphp
<x-layouts.employee :title="__('ctr::ctr.ui.mine_title')">
    <ul class="space-y-2">
        @forelse ($rows as $c)
            <li><a href="{{ route('ctr.mine.show', $c) }}" class="flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft">
                <span class="min-w-0"><span class="block font-semibold break-words">{{ $c->template->name }}</span><span class="text-muted break-words tabular-nums">{{ $c->label() }} · {{ DateText::date($c->start_date) }}</span></span>@include('ctr::status', ['status' => $c->displayStatus()])</a></li>
        @empty
            <li><x-ui.card><x-ui.empty-state icon="document-check" :title="__('ctr::ctr.ui.mine_empty_title')" :description="__('ctr::ctr.ui.mine_empty_body')" /></x-ui.card></li>
        @endforelse
    </ul>
</x-layouts.employee>
