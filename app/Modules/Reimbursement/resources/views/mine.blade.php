@php use App\Support\Locale\DateText; use Illuminate\Support\Number; @endphp
<x-layouts.employee :title="__('rei::rei.ui.mine_title')">
    <x-nav.requests />
    @include('rei::feedback')
    @if ($canCreate)<div class="mb-4"><x-ui.button :href="route('rei.mine.create')" icon="plus">{{ __('rei::rei.ui.create') }}</x-ui.button></div>@endif
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('common.home.unlinked_title')" :description="__('common.home.unlinked_body')" /></x-ui.card>
    @else
        <ul class="space-y-2">
            @forelse ($rows as $c)
                <li><a href="{{ route('rei.mine.show', $c) }}" class="flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft">
                    <span class="min-w-0"><span class="block font-semibold break-words">{{ $c->category->name }} · <span class="tabular-nums">{{ Number::currency($c->amount, 'IDR', precision: 0) }}</span></span><span class="text-muted tabular-nums">{{ $c->number() }} · {{ DateText::date($c->expense_date) }}</span></span>@include('rei::status', ['status' => $c->getAttribute('status')])</a></li>
            @empty
                <li><x-ui.card><x-ui.empty-state icon="receipt-percent" :title="__('rei::rei.ui.mine_empty_title')" :description="__('rei::rei.ui.mine_empty_body')" /></x-ui.card></li>
            @endforelse
        </ul>
        <div class="mt-3">{{ $rows->links() }}</div>
    @endif
</x-layouts.employee>
