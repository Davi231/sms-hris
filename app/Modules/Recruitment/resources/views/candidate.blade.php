@php use App\Support\Locale\DateText; use App\Support\Time\BusinessDate; use Illuminate\Support\Str; $s = $application->snapshot;
    $area = 'w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft sm:text-sm'; @endphp
<x-layouts.management :title="$s['name']" :description="$application->reference.' · '.$vacancy->title" :breadcrumbs="[['label' => __('common.nav.management.recruitment')], ['label' => $vacancy->number(), 'href' => route('ats.candidates', $vacancy)], ['label' => $application->reference]]">
    @include('ats::feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card :title="__('ats::ats.ui.profile')">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    @foreach (['email' => $s['email'], 'phone' => $s['phone'], 'city' => $s['city'], 'education' => $s['last_education']] as $k => $val)<div><dt class="text-muted">{{ __('car::car.ui.'.$k) }}</dt><dd class="break-words">{{ $val }}</dd></div>@endforeach
                    <div class="sm:col-span-2"><dt class="text-muted">{{ __('car::car.ui.experience') }}</dt><dd class="whitespace-pre-line break-words">{{ $s['experience'] ?? '–' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-muted">{{ __('car::car.ui.cover_note') }}</dt><dd class="whitespace-pre-line break-words">{{ $application->cover_note ?? '–' }}</dd></div>
                </dl>
                @if ($canDownload)<x-ui.button :href="route('ats.candidate.cv', $application)" variant="secondary" icon="arrow-down-tray" class="mt-3" data-no-busy>{{ __('ats::ats.ui.download_cv') }}</x-ui.button>@endif
            </x-ui.card>
            @if ($candidacy && $candidacy->interviews->isNotEmpty())
                <x-ui.card :title="__('ats::ats.ui.interviews')">
                    @foreach ($candidacy->interviews as $i)
                        <div class="border-b border-line py-3 text-sm last:border-0">
                            <p class="font-semibold tabular-nums">{{ DateText::dateTime($i->scheduled_at) }} · {{ __('ats::ats.interview.'.$i->status) }}</p>
                            <p class="text-muted break-words">{{ $i->place }}@if ($i->interviewer) · {{ $i->interviewer }}@endif</p>
                            @if ($i->result)<p class="break-words">{{ $i->result }}</p>@endif
                            @if ($i->status === 'scheduled' && $canSchedule)
                                <form method="POST" action="{{ route('ats.interview.record', $i) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                                    <div class="min-w-48 flex-1"><x-ui.input name="result" id="result-{{ $i->id }}" :label="__('ats::ats.ui.result')" :required="true" /></div>
                                    <x-ui.button type="submit" name="status" value="done" variant="secondary" icon="check">{{ __('ats::ats.interview.done') }}</x-ui.button>
                                    <x-ui.button type="submit" name="status" value="cancelled" variant="secondary" icon="x-mark">{{ __('ats::ats.interview.cancelled') }}</x-ui.button></form>
                            @endif
                        </div>
                    @endforeach
                </x-ui.card>
            @endif
            @if ($candidacy)
                <x-ui.card :title="__('ats::ats.ui.history')">
                    @foreach ($candidacy->events as $e)<p class="border-b border-line py-2 text-sm last:border-0 break-words"><span class="font-semibold">{{ __('ats::ats.events.'.$e->type) }}</span>@if ($e->detail) · {{ $e->detail }}@endif @if ($e->note) · {{ $e->note }}@endif <span class="text-muted tabular-nums">— {{ $actors->get($e->actor_id, '–') }}, {{ DateText::dateTime($e->created_at) }}</span></p>@endforeach
                </x-ui.card>
            @endif
        </div>
        <div class="space-y-4 xl:self-start">
            <x-ui.card :title="__('ats::ats.ui.stage')">
                <p class="font-display text-lg font-bold">{{ $application->getAttribute('status') === 'withdrawn' ? __('car::car.status.withdrawn') : ($candidacy?->outcome ? __('ats::ats.outcome.'.$candidacy->outcome) : ($candidacy?->stage_name ?? __('ats::ats.ui.new_stage'))) }}</p>
                @if ($candidacy?->outcome_reason)<p class="text-sm break-words">{{ $candidacy->outcome_reason }}</p>@endif
                @if ($candidacy?->employee)<p class="text-sm font-semibold">{{ __('ats::ats.ui.hired_as', ['number' => $candidacy->employee->employee_number]) }}</p>@endif
                @if ($running && $canScreen)
                    <form method="POST" action="{{ route('ats.move', $application) }}" class="mt-3 space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.select name="stage_id" :label="__('ats::ats.ui.move_to')" :required="true">@foreach ($stages as $st)<option value="{{ $st->id }}" @selected($candidacy?->stage_id === $st->id)>{{ $st->name }}</option>@endforeach</x-ui.select>
                        <x-ui.input name="reason" id="move-reason" :label="__('ats::ats.ui.reason')" :required="true" maxlength="500" />
                        <x-ui.button type="submit" icon="arrow-right">{{ __('ats::ats.ui.move') }}</x-ui.button></form>
                    <x-ui.modal-confirm id="reject-candidate" :name="$s['name']" :title="__('ats::ats.ui.reject_candidate')" :impact="__('ats::ats.ui.reject_candidate_impact')" :confirm-label="__('ats::ats.ui.reject')" :action="route('ats.reject', $application)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                        <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="x-circle" class="mt-2">{{ __('ats::ats.ui.reject_candidate') }}</x-ui.button></x-slot:trigger></x-ui.modal-confirm>
                @endif
                @if ($candidacy?->outcome === 'rejected' && $canScreen)
                    <x-ui.modal-confirm id="reopen-candidate" :name="$s['name']" :title="__('ats::ats.ui.reopen')" :impact="__('ats::ats.ui.reopen_impact')" :confirm-label="__('ats::ats.ui.reopen')" :action="route('ats.reopen', $application)" variant="primary" :fields="['key' => (string) Str::uuid()]">
                        <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="arrow-path" class="mt-2">{{ __('ats::ats.ui.reopen') }}</x-ui.button></x-slot:trigger></x-ui.modal-confirm>
                @endif
            </x-ui.card>
            @can('ASM.view')@include('asm::candidate_panel', ['application' => $application])@endcan
            @if ($canSchedule)
                <x-ui.card :title="__('ats::ats.ui.schedule')"><form method="POST" action="{{ route('ats.interview', $application) }}" class="space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.input name="scheduled_at" type="datetime-local" :label="__('ats::ats.ui.when')" :required="true" />
                    <x-ui.input name="place" :label="__('ats::ats.ui.place')" :required="true" maxlength="200" />
                    <x-ui.input name="interviewer" :label="__('ats::ats.ui.interviewer')" maxlength="150" />
                    <x-ui.button type="submit" variant="secondary" icon="calendar-days">{{ __('ats::ats.ui.schedule') }}</x-ui.button></form></x-ui.card>
            @endif
            @if ($offer || $canOffer)
                <x-ui.card :title="__('ats::ats.ui.offer')">
                    @if ($offer)<p class="text-sm break-words tabular-nums">{{ $offer->position_title }} · {{ __('ats::ats.ui.starts', ['date' => DateText::date($offer->start_date)]) }} · {{ __('ats::ats.ui.expires', ['date' => DateText::date($offer->expires_on)]) }}</p>
                        <p class="font-semibold">{{ __('ats::ats.offer_status.'.($offer->expired() ? 'expired' : $offer->status())) }}</p>@endif
                    @if ($canOffer && (! $offer || in_array($offer->status(), ['draft', 'returned']) || $offer->expired()))
                        <form method="POST" action="{{ route('ats.offer', $application) }}" class="mt-2 space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                            <x-ui.input name="position_title" :label="__('ats::ats.ui.position_title')" :value="$offer?->position_title ?? $vacancy->title" :required="true" />
                            <x-ui.input name="start_date" type="date" :label="__('ats::ats.ui.start_date')" :value="$offer?->start_date->toDateString()" :required="true" />
                            <x-ui.input name="expires_on" type="date" :label="__('ats::ats.ui.expires_on')" :value="$offer?->expires_on->toDateString()" :required="true" />
                            <x-ui.input name="note" id="offer-note" :label="__('ats::ats.ui.note')" :value="$offer?->note" />
                            <x-ui.button type="submit" variant="secondary" icon="check">{{ __('ats::ats.ui.save_offer') }}</x-ui.button></form>
                    @endif
                    @if ($canSubmitOffer)<form method="POST" action="{{ route('ats.offer.submit', $offer) }}" class="mt-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" icon="paper-airplane">{{ __('ats::ats.ui.submit') }}</x-ui.button></form>@endif
                    @if ($canDecideOffer)<form method="POST" action="{{ route('ats.offer.decide', $offer) }}" class="mt-2 space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="reason" id="offer-reason" :label="__('ats::ats.ui.note')" />
                        <div class="flex flex-wrap gap-2"><x-ui.button type="submit" name="decision" value="approve" icon="check-badge">{{ __('ats::ats.ui.approve_offer') }}</x-ui.button><x-ui.button type="submit" name="decision" value="return" variant="secondary">{{ __('ats::ats.ui.return') }}</x-ui.button></div></form>@endif
                    @if ($canRespond)<form method="POST" action="{{ route('ats.offer.response', $offer) }}" class="mt-2 space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="note" id="response-note" :label="__('ats::ats.ui.response_note')" :required="true" />
                        <div class="flex flex-wrap gap-2"><x-ui.button type="submit" name="decision" value="accept" variant="secondary">{{ __('ats::ats.ui.accepted_by_candidate') }}</x-ui.button><x-ui.button type="submit" name="decision" value="decline" variant="secondary">{{ __('ats::ats.ui.declined_by_candidate') }}</x-ui.button></div></form>@endif
                </x-ui.card>
            @endif
            @if ($canHire)
                <x-ui.card :title="__('ats::ats.ui.hire')"><form method="POST" action="{{ route('ats.hire', $application) }}" class="space-y-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.input name="join_date" type="date" :label="__('ats::ats.ui.join_date')" :value="$offer->start_date->toDateString()" />
                    <x-ui.input name="existing_number" :label="__('ats::ats.ui.existing_number')" :hint="__('ats::ats.ui.existing_hint')" />
                    <x-ui.button type="submit" icon="user-plus">{{ __('ats::ats.ui.hire') }}</x-ui.button></form></x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.management>
