@php use App\Support\Locale\DateText; use Illuminate\Support\Number; @endphp
<x-ui.card><dl class="grid gap-3 text-sm sm:grid-cols-2">
    @foreach ([['category', $claim->category->name], ['expense_date', DateText::date($claim->expense_date)], ['amount', Number::currency($claim->amount, 'IDR', precision: 0)], ['channel', $claim->channel ? __('rei::rei.channel.'.$claim->channel) : '—']] as [$label, $value])
        <div><dt class="text-muted">{{ __('rei::rei.ui.'.$label) }}</dt><dd class="font-semibold break-words tabular-nums">{{ $value }}</dd></div>
    @endforeach
    <div class="sm:col-span-2"><dt class="text-muted">{{ __('rei::rei.ui.note') }}</dt><dd class="whitespace-pre-line break-words">{{ $claim->description }}</dd></div>
    @if ($claim->decision_note)<div class="sm:col-span-2"><dt class="text-muted">{{ __('rei::rei.ui.decision_note') }}</dt><dd class="break-words">{{ $claim->decision_note }}</dd></div>@endif
    @if ($claim->payment_reference)<div class="sm:col-span-2"><dt class="text-muted">{{ __('rei::rei.ui.reference') }}</dt><dd class="break-words tabular-nums">{{ $claim->payment_reference }} · {{ DateText::dateTime($claim->paid_at) }}</dd></div>@endif
</dl>
    @if ($canDownload)<a href="{{ route($evidenceRoute, $claim) }}" class="mt-3 inline-flex min-h-11 items-center gap-2 font-semibold text-royal break-all"><x-ui.icon name="paper-clip" class="size-5 shrink-0" />{{ $claim->evidence_name }}</a>@endif
</x-ui.card>
@if ($claim->versions->isNotEmpty())
    <x-ui.card :title="__('rei::rei.ui.history')">
        @foreach ($claim->versions as $old)
            <div class="border-b border-field/20 py-2 text-sm last:border-0"><p class="font-semibold tabular-nums">v{{ $old->version }} · {{ DateText::date($old->expense_date) }} · {{ Number::currency($old->amount, 'IDR', precision: 0) }}</p>
                <p class="text-muted break-words">{{ $old->description }} · {{ $old->evidence_name }}</p>@if ($old->decision_note)<p class="break-words">{{ __('rei::rei.ui.decision_note') }}: {{ $old->decision_note }}</p>@endif</div>
        @endforeach
    </x-ui.card>
@endif
