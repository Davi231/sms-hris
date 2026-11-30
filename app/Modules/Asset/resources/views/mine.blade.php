@php use App\Support\Locale\DateText; @endphp
<x-layouts.employee :title="__('ast::ast.ui.mine_title')">
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('common.home.unlinked_title')" :description="__('common.home.unlinked_body')" /></x-ui.card>
    @else
        <ul class="space-y-2">
            @forelse ($rows as $h)
                <li class="rounded-card bg-white p-4 text-sm shadow-soft"><p class="font-semibold break-words">{{ $h->asset->name }}</p><p class="text-muted break-words tabular-nums">{{ $h->asset->code }} · ×{{ $h->quantity }} · {{ DateText::date($h->assigned_on) }}</p>
                    <p class="mt-1">{{ $h->outcome ? __('ast::ast.outcome.'.$h->outcome) : __('ast::ast.ui.held') }}@if ($h->returned_on) · {{ DateText::date($h->returned_on) }}@endif</p></li>
            @empty
                <li><x-ui.card><x-ui.empty-state icon="archive-box" :title="__('ast::ast.ui.mine_empty_title')" :description="__('ast::ast.ui.mine_empty_body')" /></x-ui.card></li>
            @endforelse
        </ul>
    @endif
</x-layouts.employee>
