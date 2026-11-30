@php
    use App\Modules\Attendance\MyToday;
    use App\Modules\Site\Models\Site;
    use App\Support\Locale\DateText;
    use Illuminate\Support\Str;
@endphp
{{-- ATT portal Employee. Pesan sukses hanya muncul dari server; lokasi diambil hanya di formulir clock. --}}
<x-layouts.employee :title="__('att::att.ui.mine_title')">
    @include('att::partials_feedback')
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('att::att.ui.unlinked_title')" :description="__('att::att.ui.unlinked_body')" /></x-ui.card>
    @else
        @php $subject = $today['shift'] ?? $today['record']; @endphp
        <x-ui.card :title="__('att::att.ui.today')">
            @if ($subject)
                <p class="text-sm font-semibold break-words">{{ $subject->site->name }}</p>
                <p class="mt-1 flex flex-wrap gap-2 text-sm">@include('att::times', ['record' => $today['record'], 'shift' => $today['shift']])</p>
                @if ($today['status'])<p class="mt-2">@include('att::status', ['status' => $today['status']])</p>@endif
            @endif
            @if ($today['action'])
                <form method="POST" action="{{ route('att.clock') }}" enctype="multipart/form-data" class="mt-3 space-y-3" data-clock-form>@csrf
                    <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="type" value="{{ $today['action'] }}">
                    <input type="hidden" name="latitude" value=""><input type="hidden" name="longitude" value=""><input type="hidden" name="accuracy" value="">
                    <p class="rounded-control bg-light p-3 text-sm" role="status" aria-live="polite" data-location-status
                       data-searching="{{ __('att::att.location_status.searching') }}" data-found="{{ __('att::att.location_status.found') }}" data-denied="{{ __('att::att.location_status.denied') }}"
                       data-failed="{{ __('att::att.location_status.failed') }}" data-unsupported="{{ __('att::att.location_status.unsupported') }}">{{ __('att::att.location_status.needed') }}</p>
                    @if ($today['selfie'])
                        <x-ui.input name="photo" type="file" accept="image/*" capture="user" :label="__('att::att.ui.selfie')" :hint="__('att::att.ui.selfie_hint')" :required="true" />
                        <img data-photo-preview hidden alt="{{ __('att::att.ui.selfie_preview') }}" class="mx-auto max-h-48 rounded-card">
                    @endif
                    <x-ui.button type="submit" variant="accent" icon="arrow-right" class="w-full justify-center">{{ __($today['action'] === 'in' ? 'att::att.ui.clock_in' : 'att::att.ui.clock_out') }}</x-ui.button>
                </form>
            @else
                <x-ui.alert variant="info" class="mt-3">{{ $today['message'] }}</x-ui.alert>
            @endif
            <x-ui.button :href="route('att.mine.correction')" variant="secondary" size="sm" icon="pencil-square" class="mt-3">{{ __('att::att.ui.request_correction') }}</x-ui.button>
        </x-ui.card>

        <h2 class="mb-2 mt-5 font-display text-lg font-bold">{{ __('att::att.ui.history') }}</h2>
        <ul class="space-y-2">
            @forelse ($history as $day)
                <li class="rounded-card bg-white p-4 shadow-soft">
                    <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-display font-bold tabular-nums">{{ DateText::weekday($day['date']) }}</p>@include('att::status', ['status' => $day['status']])</div>
                    <p class="mt-1 flex flex-wrap gap-2 text-sm">@if ($day['record'] || $day['shift']?->kind === 'shift')@include('att::times', ['record' => $day['record'], 'shift' => $day['shift']])@endif</p>
                    <p class="mt-1 text-sm text-muted break-words">{{ $day['site']->name }}@if ($day['record']) · {{ __('att::att.state.'.$day['record']->state) }}@endif @if ($day['late'] > 0) · {{ __('att::att.ui.late_by', ['minutes' => $day['late']]) }}@endif</p>
                    @if ($day['status'] !== 'off' && $day['status'] !== 'scheduled')<a class="inline-flex min-h-11 items-center text-sm font-semibold text-royal underline" href="{{ route('att.mine.correction', ['date' => $day['date']]) }}">{{ __('att::att.ui.request_correction') }}</a>@endif
                </li>
            @empty
                <li><x-ui.card><x-ui.empty-state icon="clock" :title="__('att::att.ui.history_empty')" :description="__('att::att.ui.history_empty_body')" /></x-ui.card></li>
            @endforelse
        </ul>

        @if ($corrections->isNotEmpty())
            <h2 class="mb-2 mt-5 font-display text-lg font-bold">{{ __('att::att.ui.my_corrections') }}</h2>
            <ul class="space-y-2">
                @foreach ($corrections as $c)
                    <li class="rounded-card bg-white p-4 text-sm shadow-soft"><div class="flex flex-wrap items-center justify-between gap-2"><span class="font-semibold tabular-nums">{{ DateText::date($c->work_date) }}</span>@include('att::state', ['state' => $c->getAttribute('status')])</div><p class="mt-1 text-muted break-words">{{ $c->number() }} · {{ $c->reason }}</p></li>
                @endforeach
            </ul>
        @endif
    @endif
</x-layouts.employee>
