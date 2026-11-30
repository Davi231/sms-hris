@php use App\Support\Locale\DateText; @endphp
<x-layouts.management :title="__('ast::ast.ui.recap')" :breadcrumbs="[['label' => __('ast::ast.ui.title'), 'href' => route('ast.index')], ['label' => __('ast::ast.ui.recap')]]">
    <x-ui.card :padded="false" class="mb-4">
        @if ($summary->isEmpty())
            <x-ui.empty-state icon="archive-box" :title="__('ast::ast.ui.empty_title')" :description="__('ast::ast.ui.empty_body')" />
        @else
            <div class="overflow-x-auto"><table class="w-full text-sm tabular-nums"><thead><tr class="border-b border-field/40 text-left text-muted">@foreach (['type', 'units', 'available', 'assigned', 'repair', 'lost', 'stock'] as $c)<th scope="col" class="p-3 font-semibold">{{ __('ast::ast.column.'.$c) }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($summary as $type => $row)<tr class="border-b border-field/20"><th scope="row" class="p-3 text-left font-semibold break-words">{{ $type }}</th>@foreach (['units', 'available', 'assigned', 'repair', 'lost', 'stock'] as $c)<td class="p-3">{{ $row[$c] }}</td>@endforeach</tr>@endforeach</tbody></table></div>
        @endif
    </x-ui.card>
    <x-ui.card :title="__('ast::ast.ui.outstanding', ['count' => $outstanding->total()])">
        @forelse ($outstanding as $h)
            <a href="{{ route('ast.show', $h->asset_id) }}" class="block min-h-11 border-b border-field/20 py-3 text-sm last:border-0"><span class="font-semibold break-words">{{ $h->asset->code }} · {{ $h->asset->name }}</span><span class="block text-muted break-words">{{ $h->employee?->full_name ?? $h->site?->name }} · {{ DateText::date($h->assigned_on) }}</span></a>
        @empty
            <p class="text-sm text-muted">{{ __('ast::ast.ui.none_outstanding') }}</p>
        @endforelse
        <div class="mt-3">{{ $outstanding->links() }}</div>
    </x-ui.card>
</x-layouts.management>
