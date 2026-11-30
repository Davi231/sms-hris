@php use App\Support\Locale\DateText; @endphp
<x-layouts.management :title="__('trn::trn.ui.readiness')" :description="__('trn::trn.ui.readiness_help')" :breadcrumbs="[['label' => __('trn::trn.ui.title'), 'href' => route('trn.index')], ['label' => __('trn::trn.ui.readiness')]]">
    @include('trn::tabs')
    <x-ui.card :padded="false">
        @if ($lines->isEmpty())
            <x-ui.empty-state icon="clipboard-document-check" :title="__('trn::trn.ui.no_requirement_title')" :description="__('trn::trn.ui.no_requirement_body')" />
        @else
            @foreach ($lines as $line)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-field/20 p-4 text-sm last:border-0"><span class="min-w-0 break-words"><span class="font-semibold">{{ $line['employee']->full_name }}</span> · {{ $line['course']->name }}@if ($line['expires_on']) · <span class="tabular-nums">{{ DateText::date($line['expires_on']) }}</span>@endif</span>@include('trn::status', ['status' => $line['state']])</div>
            @endforeach
        @endif
    </x-ui.card>
</x-layouts.management>
