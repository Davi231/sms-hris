@php use Illuminate\Support\Str; $status = $claim->getAttribute('status'); @endphp
<x-layouts.employee :title="$claim->number()">
    @include('rei::feedback')
    <div class="space-y-3">
        <div>@include('rei::status', ['status' => $status])</div>
        @include('rei::detail', ['evidenceRoute' => 'rei.mine.evidence', 'canDownload' => true])
        @if ($status === 'returned')
            <x-ui.card><form method="POST" action="{{ route('rei.mine.update', $claim) }}" enctype="multipart/form-data" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                @include('rei::fields')
                <x-ui.button type="submit" icon="paper-airplane">{{ __('rei::rei.ui.resubmit') }}</x-ui.button></form></x-ui.card>
        @endif
        @if (in_array($status, ['in_review', 'returned'], true))
            <x-ui.card><form method="POST" action="{{ route('rei.mine.cancel', $claim) }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="reason" :label="__('rei::rei.ui.cancel_reason')" :required="true" maxlength="500" /><x-ui.button type="submit" variant="secondary" icon="x-mark">{{ __('rei::rei.ui.cancel') }}</x-ui.button></form></x-ui.card>
        @endif
    </div>
</x-layouts.employee>
