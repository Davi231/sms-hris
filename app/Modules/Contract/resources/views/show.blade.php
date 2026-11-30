@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="$contract->label()" :description="$contract->employee->full_name.' · '.$contract->template->name" :breadcrumbs="[['label' => __('common.nav.management.hr_administration')], ['label' => __('ctr::ctr.ui.title'), 'href' => route('ctr.index')]]">
    @include('ctr::feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <x-ui.card class="xl:col-span-2">
            <div class="mb-3 flex flex-wrap items-center gap-2">@include('ctr::status', ['status' => $contract->displayStatus()])<span class="text-sm text-muted tabular-nums">{{ DateText::date($contract->start_date) }} – {{ DateText::date($contract->end_date) ?? __('ctr::ctr.ui.open_ended') }}</span></div>
            @if ($contract->reason)<p class="mb-2 text-sm break-words">{{ $contract->reason }}</p>@endif
            @if ($missing && $contract->locked_at === null)<x-ui.alert variant="error" class="mb-3">{{ __('ctr::ctr.errors.missing_list', ['names' => implode(', ', $missing)]) }}</x-ui.alert>@endif
            @if ($sees)<div class="whitespace-pre-wrap rounded-control border border-line p-4 text-sm break-words">{{ $contract->body }}</div>
            @else<x-ui.alert variant="info">{{ __('ctr::ctr.ui.hidden_body') }}</x-ui.alert>@endif
        </x-ui.card>
        <div class="space-y-4 xl:self-start">
            @if ($canDownload)<x-ui.card :title="__('ctr::ctr.ui.download')"><div class="flex flex-wrap gap-2">
                @foreach (['pdf', 'docx'] as $fmt)<x-ui.button :href="route('ctr.download', [$contract, $fmt])" variant="secondary" icon="arrow-down-tray" data-no-busy>{{ strtoupper($fmt) }}</x-ui.button>@endforeach
                @if ($contract->evidence_path)<x-ui.button :href="route('ctr.evidence', $contract)" variant="secondary" icon="paper-clip" data-no-busy>{{ __('ctr::ctr.ui.evidence') }}</x-ui.button>@endif</div></x-ui.card>@endif
            @if ($canSubmit)<form method="POST" action="{{ route('ctr.submit', $contract) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" icon="paper-airplane">{{ __('ctr::ctr.ui.submit') }}</x-ui.button></form>@endif
            @if ($canDecide)<x-ui.card :title="__('ctr::ctr.ui.decision')"><form method="POST" action="{{ route('ctr.decide', $contract) }}" class="space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="reason" :label="__('ctr::ctr.ui.note')" /><div class="flex flex-wrap gap-2"><x-ui.button type="submit" name="decision" value="approve" icon="check-badge">{{ __('ctr::ctr.ui.approve') }}</x-ui.button><x-ui.button type="submit" name="decision" value="return" variant="secondary">{{ __('ctr::ctr.ui.return') }}</x-ui.button></div></form></x-ui.card>@endif
            @foreach ($steps as $step)
                <x-ui.card :title="__('ctr::ctr.step.'.$step)"><form method="POST" action="{{ route('ctr.step', [$contract, $step]) }}" enctype="multipart/form-data" class="space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    @if ($step === 'sign')<x-ui.input name="signed_on" type="date" :label="__('ctr::ctr.ui.signed_on')" :required="true" /><x-ui.input name="evidence" type="file" :label="__('ctr::ctr.ui.evidence_upload')" :required="true" accept="application/pdf,image/*" />@endif
                    @if ($step === 'terminate')<x-ui.input name="terminated_on" type="date" :label="__('ctr::ctr.ui.terminated_on')" :required="true" />@endif
                    @if (in_array($step, ['terminate', 'cancel']))<x-ui.input name="reason" id="reason-{{ $step }}" :label="__('ctr::ctr.ui.reason')" :required="true" />@endif
                    <x-ui.button type="submit" :variant="in_array($step, ['terminate', 'cancel']) ? 'secondary' : 'primary'">{{ __('ctr::ctr.step.'.$step) }}</x-ui.button></form></x-ui.card>
            @endforeach
        </div>
    </div>
</x-layouts.management>
