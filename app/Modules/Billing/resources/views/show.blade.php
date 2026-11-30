@php use App\Support\Locale\DateText; use Illuminate\Support\Number; use Illuminate\Support\Str; $status = $invoice->getAttribute('status'); $money = fn (int $v) => Number::currency($v, 'IDR', precision: 0); @endphp
<x-layouts.management :title="$invoice->label()" :description="$invoice->project->client->name.' · '.$invoice->project->name" :breadcrumbs="[['label' => __('bil::bil.ui.title'), 'href' => route('bil.index')], ['label' => $invoice->label()]]">
    @include('bil::feedback')
    <div class="space-y-4">
        <x-ui.card><p class="flex flex-wrap items-center gap-2 text-sm">@include('bil::status', ['status' => $status]) <span class="tabular-nums text-muted">{{ DateText::date($invoice->period_start) }} – {{ DateText::date($invoice->period_end) }}</span></p>
            @if ($invoice->source)<p class="mt-1 text-sm">{{ __('bil::bil.ui.adjusts', ['number' => $invoice->source->label()]) }} {{ $invoice->note }}</p>@endif
            <p class="mt-2 font-display text-2xl font-extrabold tabular-nums">{{ $status === 'draft' ? __('common.ui.unavailable') : $money($invoice->total) }}</p><p class="text-xs text-muted">{{ __('bil::bil.ui.no_tax') }}</p>
            @if ($invoice->void_reason)<p class="mt-1 text-sm break-words">{{ $invoice->void_reason }}</p>@endif</x-ui.card>
        @foreach ($invoice->issues ?? [] as $issue)<x-ui.alert variant="error">{{ $issue }}</x-ui.alert>@endforeach
        @if ($invoice->manual_items)
            <x-ui.alert :variant="$invoice->awaitsManualEntry() ? 'error' : 'info'">{{ __('bil::bil.ui.manual_items', ['numbers' => implode(', ', $invoice->manual_items)]) }}@if ($invoice->manual_note) {{ __('bil::bil.ui.manual_done', ['note' => $invoice->manual_note]) }}@endif</x-ui.alert>
            @if ($canEdit && $invoice->awaitsManualEntry())
                <x-ui.card><form method="POST" action="{{ route('bil.edit', [$invoice, 'confirm']) }}" class="flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <div class="min-w-48 flex-1"><x-ui.input name="reason" id="confirm-reason" :label="__('bil::bil.ui.confirm_reason')" :required="true" maxlength="500" /></div><x-ui.button type="submit" variant="secondary" icon="check">{{ __('bil::bil.ui.confirm') }}</x-ui.button></form></x-ui.card>
            @endif
        @endif
        <x-ui.card :title="__('bil::bil.ui.lines')">
            @forelse ($invoice->lines as $line)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-field/20 py-3 text-sm last:border-0"><span class="min-w-0 break-words"><span class="font-semibold">{{ $line->description }}</span><span class="block text-muted tabular-nums">{{ $line->quantity }} {{ __('bil::bil.unit.'.$line->unit) }} × {{ $money($line->rate) }}@if ($line->reason) · {{ $line->reason }}@endif</span></span>
                    <span class="flex items-center gap-2"><span class="font-semibold tabular-nums">{{ $money($line->amount) }}</span>@if ($canEdit && $line->source === 'adjustment')<form method="POST" action="{{ route('bil.edit', [$invoice, 'remove']) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="line_id" value="{{ $line->id }}"><x-ui.button type="submit" variant="secondary" size="sm" icon="x-mark">{{ __('bil::bil.ui.remove') }}</x-ui.button></form>@endif</span></div>
            @empty
                <p class="text-sm text-muted">{{ __('bil::bil.ui.no_lines') }}</p>
            @endforelse
        </x-ui.card>
        @if ($canEdit)
            @if ($invoice->kind === 'regular')<x-ui.card><form method="POST" action="{{ route('bil.edit', [$invoice, 'calculate']) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" icon="calculator">{{ __('bil::bil.ui.calculate') }}</x-ui.button></form></x-ui.card>@endif
            <x-ui.card :title="__('bil::bil.ui.add_line')"><form method="POST" action="{{ route('bil.edit', [$invoice, 'add']) }}" class="grid gap-3 sm:grid-cols-4">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="description" :label="__('bil::bil.ui.line_description')" :required="true" maxlength="200" /><x-ui.input name="quantity" type="number" :label="__('bil::bil.ui.quantity')" :required="true" /><x-ui.input name="rate" type="number" min="1" :label="__('bil::bil.ui.rate')" :required="true" /><x-ui.input name="reason" :id="'line-reason'" :label="__('bil::bil.ui.reason')" :required="true" maxlength="500" />
                <div><x-ui.button type="submit" variant="secondary">{{ __('bil::bil.ui.save') }}</x-ui.button></div></form></x-ui.card>
        @endif
        @if ($canDecide)
            <x-ui.card><form method="POST" action="{{ route('bil.decide', $invoice) }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.input name="reason" :id="'decision-reason'" :label="__('bil::bil.ui.decision_reason')" maxlength="500" />
                <div class="flex flex-wrap gap-2"><x-ui.button type="submit" name="decision" value="approve" icon="check">{{ __('bil::bil.ui.approve') }}</x-ui.button><x-ui.button type="submit" name="decision" value="return" variant="secondary">{{ __('bil::bil.ui.return') }}</x-ui.button><x-ui.button type="submit" name="decision" value="reject" variant="secondary">{{ __('bil::bil.ui.reject') }}</x-ui.button></div></form></x-ui.card>
        @endif
        @foreach ($steps as $step)
            <x-ui.card><form method="POST" action="{{ route('bil.step', [$invoice, $step]) }}" class="flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                @if ($step === 'paid')<div class="min-w-48 flex-1"><x-ui.input name="reference" :label="__('bil::bil.ui.reference')" :required="true" maxlength="100" /></div>@endif
                @if ($step === 'void')<div class="min-w-48 flex-1"><x-ui.input name="reason" :id="'void-reason'" :label="__('bil::bil.ui.void_reason')" :required="true" maxlength="500" /></div>@endif
                <x-ui.button type="submit" :variant="in_array($step, ['issue', 'submit'], true) ? 'primary' : 'secondary'">{{ __('bil::bil.step.'.$step) }}</x-ui.button></form></x-ui.card>
        @endforeach
        @if (in_array($status, ['issued', 'paid'], true))
            <div class="flex flex-wrap gap-2">
                @if ($canExport)<x-ui.button :href="route('bil.export', [$invoice, 'pdf'])" variant="secondary" icon="arrow-down-tray">PDF</x-ui.button><x-ui.button :href="route('bil.export', [$invoice, 'csv'])" variant="secondary" icon="arrow-down-tray">CSV</x-ui.button>@endif
                @can('BIL.manage')<form method="POST" action="{{ route('bil.store') }}" class="flex flex-wrap items-end gap-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="source_id" value="{{ $invoice->id }}"><x-ui.input name="note" :label="__('bil::bil.ui.adjust_reason')" :required="true" maxlength="500" /><x-ui.button type="submit" variant="secondary">{{ __('bil::bil.ui.adjust') }}</x-ui.button></form>@endcan
            </div>
        @endif
    </div>
</x-layouts.management>
