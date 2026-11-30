@php use Illuminate\Support\Str; $status = $claim->getAttribute('status'); @endphp
<x-layouts.management :title="$claim->number()" :description="$claim->employee->full_name.' · '.$claim->employee->employee_number" :breadcrumbs="[['label' => __('rei::rei.ui.title'), 'href' => route('rei.index')], ['label' => $claim->number()]]">
    @include('rei::feedback')
    <div class="space-y-4">
        <div class="flex flex-wrap gap-2">@include('rei::status', ['status' => $status])</div>
        @foreach ($claim->flags ?? [] as $flag)<x-ui.alert variant="info">{{ __('rei::rei.flag.'.$flag) }}</x-ui.alert>@endforeach
        @include('rei::detail', ['evidenceRoute' => 'rei.evidence'])
        @if ($canRevoke)
            <x-ui.card><form method="POST" action="{{ route('rei.step', [$claim, 'revoke']) }}" class="flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><div class="min-w-48 flex-1"><x-ui.input name="reason" id="revoke-reason" :label="__('rei::rei.ui.revoke_reason')" :required="true" maxlength="500" /></div><x-ui.button type="submit" variant="secondary" icon="x-mark">{{ __('rei::rei.step.revoke') }}</x-ui.button></form></x-ui.card>
        @endif
        @if ($canDecide)
            <x-ui.card><form method="POST" action="{{ route('rei.decide', $claim) }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="reason" :label="__('rei::rei.ui.decision_reason')" maxlength="500" />
                <div class="flex flex-wrap gap-2"><x-ui.button type="submit" name="decision" value="approve" icon="check">{{ __('rei::rei.ui.approve') }}</x-ui.button>
                    <x-ui.button type="submit" name="decision" value="return" variant="secondary" icon="arrow-uturn-left">{{ __('rei::rei.ui.return') }}</x-ui.button>
                    <x-ui.button type="submit" name="decision" value="reject" variant="secondary" icon="x-mark">{{ __('rei::rei.ui.reject') }}</x-ui.button></div></form></x-ui.card>
        @endif
        @if ($status === 'approved' && $finance)
            <x-ui.card><form method="POST" action="{{ route('rei.step', [$claim, 'finance']) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" icon="banknotes">{{ __('rei::rei.step.finance') }}</x-ui.button></form></x-ui.card>
        @endif
        @if ($status === 'approved' && $payroll && $periods->isNotEmpty())
            <x-ui.card><form method="POST" action="{{ route('rei.step', [$claim, 'payroll']) }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.select name="period_id" :label="__('rei::rei.ui.period')" :required="true">@foreach ($periods as $p)<option value="{{ $p->id }}">{{ $p->code }}</option>@endforeach</x-ui.select>
                <x-ui.button type="submit" variant="secondary" icon="wallet">{{ __('rei::rei.step.payroll') }}</x-ui.button></form></x-ui.card>
        @endif
        @if ($status === 'payment_pending' && $claim->channel === 'finance' && $finance)
            <x-ui.card><form method="POST" action="{{ route('rei.step', [$claim, 'paid']) }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="reference" :label="__('rei::rei.ui.reference')" :required="true" maxlength="100" /><x-ui.button type="submit" icon="check">{{ __('rei::rei.step.paid') }}</x-ui.button></form></x-ui.card>
        @endif
        @if ($status === 'payment_pending' && ($claim->channel === 'finance' ? $finance : $payroll))
            <x-ui.card><form method="POST" action="{{ route('rei.step', [$claim, 'detach']) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" variant="secondary" icon="arrow-uturn-left">{{ __('rei::rei.step.detach') }}</x-ui.button></form></x-ui.card>
        @endif
    </div>
</x-layouts.management>
