@php use App\Support\Locale\DateText; use Illuminate\Support\Str; $status = $case->getAttribute('status'); @endphp
<x-layouts.management :title="$case->number()" :description="$case->employee->full_name.' · '.$case->employee->employee_number" :breadcrumbs="[['label' => __('off::off.ui.title'), 'href' => route('off.index')], ['label' => $case->number()]]">
    @include('off::feedback')
    <div class="space-y-4">
        <x-ui.card><p>@include('off::status', ['status' => $status])</p><dl class="mt-2 grid gap-3 text-sm sm:grid-cols-3">
            <div><dt class="text-muted">{{ __('off::off.ui.type') }}</dt><dd class="font-semibold">{{ __('off::off.type.'.$case->type) }}</dd></div>
            <div><dt class="text-muted">{{ __('off::off.ui.effective_date') }}</dt><dd class="font-semibold tabular-nums">{{ DateText::date($case->effective_date) }}</dd></div>
            <div><dt class="text-muted">{{ __('off::off.ui.access') }}</dt><dd class="font-semibold tabular-nums">{{ $case->access_revoked_at ? DateText::dateTime($case->access_revoked_at) : __('off::off.ui.access_active') }}</dd></div>
            <div class="sm:col-span-3"><dt class="text-muted">{{ __('off::off.ui.reason') }}</dt><dd class="break-words">{{ $case->reason }}</dd></div>
            @if ($case->decision_note)<div class="sm:col-span-3"><dt class="text-muted">{{ __('off::off.ui.decision_note') }}</dt><dd class="break-words">{{ $case->decision_note }}</dd></div>@endif
        </dl></x-ui.card>
        @if ($canDecide)
            <x-ui.card><form method="POST" action="{{ route('off.decide', $case) }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.alert variant="info">{{ __('off::off.ui.approve_impact', ['name' => $case->employee->full_name, 'date' => DateText::date($case->effective_date)]) }}</x-ui.alert>
                <x-ui.input name="reason" :label="__('off::off.ui.decision_reason')" maxlength="500" />
                <div class="flex flex-wrap gap-2"><x-ui.button type="submit" name="decision" value="approve" icon="check">{{ __('off::off.ui.approve') }}</x-ui.button><x-ui.button type="submit" name="decision" value="return" variant="secondary">{{ __('off::off.ui.return') }}</x-ui.button><x-ui.button type="submit" name="decision" value="reject" variant="secondary">{{ __('off::off.ui.reject') }}</x-ui.button></div></form></x-ui.card>
        @endif
        @if ($canResubmit)
            <x-ui.card><form method="POST" action="{{ route('off.resubmit', $case) }}" class="grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">@include('off::fields')<div><x-ui.button type="submit">{{ __('off::off.ui.resubmit') }}</x-ui.button></div></form></x-ui.card>
        @endif
        @if ($case->items->isNotEmpty())
            <x-ui.card :title="__('off::off.ui.checklist')">
                @foreach ($case->items as $item)
                    <div class="border-b border-field/20 py-3 text-sm last:border-0">
                        <p class="flex flex-wrap items-center justify-between gap-2"><span class="min-w-0 break-words"><span class="text-muted">{{ __('off::off.kind.'.$item->kind) }}</span> · {{ $item->label }}</span><x-ui.status-chip :status="['pending' => 'pending', 'done' => 'approved', 'waived' => 'new'][$item->status]" :label="__('off::off.item_status.'.$item->status)" /></p>
                        @if ($item->note)<p class="text-muted break-words">{{ $item->note }}</p>@endif
                        @if ($item->status === 'pending' && (($can['item'] && $item->kind === 'manual') || $can['waive']))
                            <div class="mt-2 flex flex-wrap gap-3">
                                @if ($can['item'] && $item->kind === 'manual')<form method="POST" action="{{ route('off.step', [$case, 'item']) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="item_id" value="{{ $item->id }}"><x-ui.button type="submit" variant="secondary" size="sm" icon="check">{{ __('off::off.step.item') }}</x-ui.button></form>@endif
                                @if ($can['waive'])<form method="POST" action="{{ route('off.step', [$case, 'waive']) }}" class="flex flex-wrap items-end gap-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="item_id" value="{{ $item->id }}"><x-ui.input name="note" :id="'waive-'.$item->id" :label="__('off::off.ui.waive_reason')" :required="true" maxlength="500" /><x-ui.button type="submit" variant="secondary" size="sm">{{ __('off::off.step.waive') }}</x-ui.button></form>@endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </x-ui.card>
        @endif
        @if ($case->settlement_status)
            <x-ui.card :title="__('off::off.ui.settlement')"><p class="text-sm break-words">{{ __('off::off.settlement.'.$case->settlement_status) }} · {{ $case->settlement_note }}@if ($case->settlement_reference) · {{ $case->settlement_reference }}@endif</p></x-ui.card>
        @endif
        @foreach (['refresh', 'revoke', 'send', 'review', 'complete', 'archive', 'cancel'] as $step)
            @if ($can[$step] && ! ($step === 'review' && $case->settlement_status !== 'sent') && ! (in_array($step, ['revoke', 'cancel'], true) && $case->access_revoked_at))
                <x-ui.card><form method="POST" action="{{ route('off.step', [$case, $step]) }}" class="flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    @if (in_array($step, ['send', 'cancel'], true))<div class="min-w-48 flex-1"><x-ui.input name="note" :id="'note-'.$step" :label="__('off::off.note.'.$step)" :required="true" maxlength="1000" /></div>@endif
                    @if ($step === 'review')<div class="min-w-48 flex-1"><x-ui.input name="reference" :label="__('off::off.ui.reference')" :required="true" maxlength="100" /></div>@endif
                    <x-ui.button type="submit" :variant="$step === 'complete' ? 'primary' : 'secondary'">{{ __('off::off.step.'.$step) }}</x-ui.button></form></x-ui.card>
            @endif
        @endforeach
    </div>
</x-layouts.management>
