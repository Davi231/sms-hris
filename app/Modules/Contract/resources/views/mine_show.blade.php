<x-layouts.employee :title="$contract->label()">
    <div class="rounded-card bg-white p-4 shadow-soft">@include('ctr::status', ['status' => $contract->displayStatus()])<div class="mt-3 whitespace-pre-wrap text-sm break-words">{{ $contract->body }}</div></div>
    @if ($canDownload)<div class="mt-3 grid grid-cols-2 gap-2">@foreach (['pdf', 'docx'] as $fmt)<x-ui.button :href="route('ctr.mine.download', [$contract, $fmt])" variant="secondary" icon="arrow-down-tray" class="justify-center" data-no-busy>{{ strtoupper($fmt) }}</x-ui.button>@endforeach</div>@endif
    <x-ui.button :href="route('ctr.mine')" variant="secondary" icon="chevron-left" class="mt-2 w-full justify-center">{{ __('ctr::ctr.ui.back') }}</x-ui.button>
</x-layouts.employee>
