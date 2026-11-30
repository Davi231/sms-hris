@php use App\Support\Locale\DateText; @endphp
<x-layouts.employee :title="__('hlp::hlp.ui.mine_title')">
    @include('hlp::feedback')
    @if ($canCreate)<div class="mb-4"><x-ui.button :href="route('hlp.mine.create')" icon="plus">{{ __('hlp::hlp.ui.create') }}</x-ui.button></div>@endif
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('common.home.unlinked_title')" :description="__('common.home.unlinked_body')" /></x-ui.card>
    @else
        <ul class="space-y-2">
            @forelse ($rows as $t)
                <li><a href="{{ route('hlp.mine.show', $t) }}" class="flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft">
                    <span class="min-w-0"><span class="block font-semibold break-words">{{ $t->subject }}</span><span class="text-muted break-words tabular-nums">{{ $t->number }} · {{ $t->category->name }} · {{ DateText::date($t->created_at) }}</span></span>@include('hlp::status', ['status' => $t->status])</a></li>
            @empty
                <li><x-ui.card><x-ui.empty-state icon="lifebuoy" :title="__('hlp::hlp.ui.mine_empty_title')" :description="__('hlp::hlp.ui.mine_empty_body')" /></x-ui.card></li>
            @endforelse
        </ul>
        <div class="mt-3">{{ $rows->links() }}</div>
    @endif
</x-layouts.employee>
