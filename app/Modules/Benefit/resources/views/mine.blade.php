@php use App\Support\Locale\DateText; @endphp
<x-layouts.employee :title="__('ben::ben.ui.mine_title')">
    <ul class="space-y-2">
        @forelse ($rows as $r)<li class="rounded-card bg-white p-4 text-sm shadow-soft"><p class="font-semibold break-words">{{ $r->program->name }}</p><p class="text-muted break-words tabular-nums">{{ $r->member_number ?? __('ben::ben.ui.no_number') }} · {{ __('ben::ben.status.'.$r->status) }} · {{ DateText::date($r->effective_from) }} – {{ DateText::date($r->effective_to) ?? '…' }}</p></li>
        @empty<li><x-ui.card><x-ui.empty-state icon="heart" :title="__('ben::ben.ui.empty_title')" :description="__('ben::ben.ui.mine_empty_body')" /></x-ui.card></li>@endforelse
    </ul>
</x-layouts.employee>
