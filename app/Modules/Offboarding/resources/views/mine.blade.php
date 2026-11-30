@php use App\Support\Locale\DateText; @endphp
<x-layouts.employee :title="__('off::off.ui.mine_title')">
    @if ($case === null)
        <x-ui.card><x-ui.empty-state icon="arrow-right-start-on-rectangle" :title="__('off::off.ui.mine_empty_title')" :description="__('off::off.ui.mine_empty_body')" /></x-ui.card>
    @else
        <x-ui.card class="mb-3"><p>@include('off::status', ['status' => $case->getAttribute('status')])</p><p class="mt-2 text-sm tabular-nums">{{ __('off::off.ui.effective_date') }}: <span class="font-semibold">{{ DateText::date($case->effective_date) }}</span></p><p class="mt-1 text-sm text-muted">{{ __('off::off.ui.access_notice') }}</p></x-ui.card>
        <ul class="space-y-2">
            @foreach ($case->items->whereIn('kind', ['manual', 'asset', 'claim', 'ticket']) as $item)
                <li class="flex flex-wrap items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft"><span class="min-w-0 break-words">{{ $item->label }}</span><x-ui.status-chip :status="['pending' => 'pending', 'done' => 'approved', 'waived' => 'new'][$item->status]" :label="__('off::off.item_status.'.$item->status)" /></li>
            @endforeach
        </ul>
    @endif
</x-layouts.employee>
