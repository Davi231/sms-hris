@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
{{-- Portal Career: jadwal dan penawaran milik pelamar sendiri (CAR-004). $candidacy dari composer. --}}
@if ($candidacy && $candidacy->interviews->where('status', 'scheduled')->isNotEmpty())
    <x-ui.card class="mt-3 max-w-2xl" :title="__('ats::ats.ui.interviews')">
        @foreach ($candidacy->interviews->where('status', 'scheduled') as $i)<p class="text-sm break-words tabular-nums"><strong>{{ DateText::dateTime($i->scheduled_at) }}</strong> · {{ $i->place }}</p>@endforeach
    </x-ui.card>
@endif
@php $offer = $candidacy?->offers->first(fn ($o) => in_array($o->status(), ['offered', 'accepted', 'declined'], true)); @endphp
@if ($offer)
    <x-ui.card class="mt-3 max-w-2xl" :title="__('ats::ats.ui.offer')">
        <p class="text-sm break-words tabular-nums">{{ $offer->position_title }} · {{ __('ats::ats.ui.starts', ['date' => DateText::date($offer->start_date)]) }} · {{ __('ats::ats.ui.expires', ['date' => DateText::date($offer->expires_on)]) }}</p>
        @if ($offer->note)<p class="whitespace-pre-line text-sm break-words">{{ $offer->note }}</p>@endif
        <p class="font-semibold">{{ __('ats::ats.offer_status.'.($offer->expired() ? 'expired' : $offer->status())) }}</p>
        @if ($offer->status() === 'offered' && ! $offer->expired())
            <form method="POST" action="{{ route('car.offer.respond', $offer) }}" class="mt-2 flex flex-wrap gap-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.button type="submit" name="decision" value="accept" variant="accent" icon="check">{{ __('ats::ats.ui.accept') }}</x-ui.button>
                <x-ui.button type="submit" name="decision" value="decline" variant="secondary" icon="x-mark">{{ __('ats::ats.ui.decline') }}</x-ui.button></form>
        @endif
    </x-ui.card>
@endif
