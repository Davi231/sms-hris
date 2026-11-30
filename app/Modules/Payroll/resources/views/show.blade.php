@php use Illuminate\Support\Number; use Illuminate\Support\Str; $rp = fn ($n) => $salary ? Number::format((float) $n, maxPrecision: 2) : __('pay::pay.ui.hidden'); @endphp
<x-layouts.management :title="__('pay::pay.ui.title').' '.$period->code" :breadcrumbs="[['label' => __('common.nav.management.compensation')], ['label' => __('pay::pay.ui.title'), 'href' => route('pay.index')]]">
    @include('pay::feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card><div class="flex flex-wrap items-center gap-2">@include('pay::status', ['status' => $period->getAttribute('status')])<span class="text-sm text-muted">{{ __('pay::pay.type.'.$period->type) }} · {{ __('pay::pay.ui.revision', ['number' => $period->revision]) }}@if ($period->published_at) · {{ __('pay::pay.ui.published') }}@endif</span></div></x-ui.card>
            <x-ui.card :title="__('pay::pay.ui.results')">
                @forelse ($results as $r)
                    <div class="border-b border-line py-3 text-sm last:border-0" data-result="{{ $r->employee->employee_number }}">
                        <div class="flex flex-wrap justify-between gap-2"><strong class="break-words">{{ $r->employee->full_name }} <span class="font-normal text-muted">{{ $r->employee->employee_number }}</span></strong><span class="font-semibold">{{ __('pay::pay.result.'.$r->status) }}</span></div>
                        @if (collect($r->issues)->contains('key', 'no_salary'))<p class="text-muted">{{ __('common.ui.unavailable') }}</p>@else<p class="tabular-nums">{{ __('pay::pay.ui.gross') }} {{ $rp($r->gross) }} · {{ __('pay::pay.ui.deductions') }} {{ $rp($r->deductions) }} · {{ __('pay::pay.ui.net') }} <strong>{{ $rp($r->net) }}</strong> · {{ __('pay::pay.ui.employer') }} {{ $rp($r->employer) }}</p>@endif
                        @if ($r->issues)<p class="text-muted break-words">@foreach ($r->issues as $issue){{ __('pay::pay.issue.'.$issue['key']) }}@if (! $loop->last); @endif @endforeach</p>@endif
                        @if ($salary)<a href="{{ route('pay.slip', [$period, $r]) }}" class="inline-flex min-h-11 items-center font-semibold text-royal">{{ __('pay::pay.ui.detail') }}</a>@endif
                    </div>
                @empty<p class="text-sm text-muted">{{ __('pay::pay.ui.no_result') }}</p>@endforelse
            </x-ui.card>
            <x-ui.card :title="__('pay::pay.ui.adjustments')">
                @foreach ($adjustments as $a)<div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 text-sm last:border-0"><p class="break-words tabular-nums">{{ $a->employee->full_name }} · {{ $a->code }} · {{ $a->name }} · {{ __('pay::pay.kind.'.$a->kind) }} · {{ $rp($a->amount) }} · {{ $a->reason }}</p>
                    @if ($canAdjust)<form method="POST" action="{{ route('pay.adjust', $period) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="remove" value="{{ $a->id }}"><x-ui.button type="submit" size="sm" variant="secondary">{{ __('pay::pay.ui.remove') }}</x-ui.button></form>@endif</div>@endforeach
                @if ($canAdjust)<form method="POST" action="{{ route('pay.adjust', $period) }}" class="mt-3 grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.input name="employee_number" :label="__('pay::pay.ui.employee_number')" :required="true" /><x-ui.input name="code" :label="__('pay::pay.ui.code')" :required="true" /><x-ui.input name="name" :label="__('pay::pay.ui.name')" :required="true" />
                    <x-ui.select name="kind" :label="__('pay::pay.ui.kind')">@foreach (['earning', 'deduction'] as $k)<option value="{{ $k }}">{{ __('pay::pay.kind.'.$k) }}</option>@endforeach</x-ui.select><x-ui.input name="amount" :label="__('pay::pay.ui.amount')" inputmode="decimal" :required="true" /><x-ui.input name="reason" :label="__('pay::pay.ui.reason')" :required="true" />
                    <x-ui.checkbox name="taxable" :label="__('pay::pay.ui.taxable')" /><div><x-ui.button type="submit" variant="secondary" icon="plus">{{ __('pay::pay.ui.add') }}</x-ui.button></div></form>@endif
            </x-ui.card>
            @if ($payments->isNotEmpty())<x-ui.card :title="__('pay::pay.ui.payments')">
                <form method="POST" action="{{ route('pay.payments', $period) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    @foreach ($payments as $p)<label class="flex min-h-11 items-center gap-3 border-b border-line text-sm last:border-0">
                        @if ($payer && $p->status === 'pending')<input type="checkbox" name="payments[]" value="{{ $p->id }}" class="ui-check size-5 shrink-0 appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal">@endif
                        <span class="break-words tabular-nums">{{ $p->reference }} · {{ $p->employee->full_name }} · {{ $salary || $payer ? Number::format((float) $p->amount) : __('pay::pay.ui.hidden') }} · {{ __('pay::pay.payment.'.$p->status) }}@if ($p->bank_reference) · {{ $p->bank_reference }}@endif</span></label>@endforeach
                    @if ($payer && $payments->contains('status', 'pending'))<div class="mt-3 flex flex-wrap items-end gap-3"><x-ui.input name="bank_reference" :label="__('pay::pay.ui.bank_reference')" :required="true" /><x-ui.button type="submit" icon="check">{{ __('pay::pay.ui.mark_paid') }}</x-ui.button></div>@endif
                </form>
                @if ($canExportBank)<x-ui.button :href="route('pay.bank', $period)" variant="secondary" icon="arrow-down-tray" class="mt-3" data-no-busy>{{ __('pay::pay.ui.export_bank') }}</x-ui.button>@endif
            </x-ui.card>@endif
        </div>
        <div class="space-y-4 xl:self-start">
            @if ($exported)<x-ui.alert variant="info">{{ __('pay::pay.ui.exported_notice') }}</x-ui.alert>@endif
            @foreach ($steps as $step)
                @if (in_array($step, ['publish', 'prepare', 'close', 'reopen', 'void_export']))
                    <x-ui.modal-confirm id="step-{{ $step }}" :name="$period->code" :title="__('pay::pay.step.'.$step)" :impact="__('pay::pay.impact.'.$step)" :confirm-label="__('pay::pay.step.'.$step)" :action="route('pay.step', [$period, $step])" :variant="in_array($step, ['reopen', 'void_export']) ? 'danger' : 'primary'" :reason="in_array($step, ['reopen', 'void_export'])" :fields="['key' => (string) Str::uuid()]">
                        <x-slot:trigger><x-ui.button type="button" :variant="in_array($step, ['reopen', 'void_export']) ? 'secondary' : 'primary'">{{ __('pay::pay.step.'.$step) }}</x-ui.button></x-slot:trigger></x-ui.modal-confirm>
                @else
                    <form method="POST" action="{{ route('pay.step', [$period, $step]) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit">{{ __('pay::pay.step.'.$step) }}</x-ui.button></form>
                @endif
            @endforeach
            @if ($canDecide)<x-ui.card :title="__('pay::pay.ui.approval')"><form method="POST" action="{{ route('pay.decide', $period) }}" class="space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.input name="reason" id="decide-reason" :label="__('pay::pay.ui.note')" />
                <div class="flex flex-wrap gap-2"><x-ui.button type="submit" name="decision" value="approve" icon="check-badge">{{ __('pay::pay.ui.approve') }}</x-ui.button><x-ui.button type="submit" name="decision" value="return" variant="secondary">{{ __('pay::pay.ui.return') }}</x-ui.button></div></form></x-ui.card>@endif
        </div>
    </div>
</x-layouts.management>
