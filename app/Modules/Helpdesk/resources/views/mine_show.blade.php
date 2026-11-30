@php $area = 'w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft sm:text-sm'; @endphp
@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.employee :title="$ticket->number">
    @include('hlp::feedback')
    <x-ui.card class="mb-3"><h2 class="font-display text-base font-bold break-words">{{ $ticket->subject }}</h2>
        <p class="mt-1">@include('hlp::status', ['status' => $ticket->status])</p>
        <p class="mt-1 text-sm text-muted break-words">{{ $ticket->category->name }} · {{ __('hlp::hlp.ui.resolve_due') }}: {{ $ticket->resolve_due_at ? DateText::dateTime($ticket->resolve_due_at) : __('hlp::hlp.ui.no_sla') }}</p>
        @if ($ticket->resolution)<p class="mt-2 whitespace-pre-line text-sm break-words">{{ __('hlp::hlp.ui.resolution') }}: {{ $ticket->resolution }}</p>@endif</x-ui.card>
    @include('hlp::thread', ['attachmentRoute' => 'hlp.mine.attachment'])
    @if ($canReply)
        <x-ui.card class="mt-3"><form method="POST" action="{{ route('hlp.mine.reply', $ticket) }}" enctype="multipart/form-data" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.field :label="__('hlp::hlp.ui.reply')" id="message" :required="true" :error="$errors->first('message') ?: null"><textarea id="message" name="message" rows="4" maxlength="5000" required class="{{ $area }}">{{ old('message') }}</textarea></x-ui.field>
            <x-ui.input name="attachment" type="file" :label="__('hlp::hlp.ui.attachment')" accept=".pdf,.jpg,.jpeg,.png" />
            <x-ui.button type="submit" icon="paper-airplane">{{ __('hlp::hlp.ui.send') }}</x-ui.button></form></x-ui.card>
    @endif
    @foreach ($steps as $step)
        <x-ui.card class="mt-3"><form method="POST" action="{{ route('hlp.mine.step', [$ticket, $step]) }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.input name="reason" :label="__('hlp::hlp.reason.'.$step)" :required="$step !== 'close'" maxlength="2000" />
            <x-ui.button type="submit" variant="secondary">{{ __('hlp::hlp.step.'.$step) }}</x-ui.button></form></x-ui.card>
    @endforeach
</x-layouts.employee>
