@php use App\Support\Locale\DateText; use Illuminate\Support\Str; $status = $vacancy->expired() ? 'expired' : $vacancy->getAttribute('status'); @endphp
<x-layouts.management :title="$vacancy->number()" :description="$vacancy->title" :breadcrumbs="[['label' => __('common.nav.management.recruitment')], ['label' => __('ats::ats.ui.title'), 'href' => route('ats.index')], ['label' => $vacancy->number()]]">
    @include('ats::feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card>
                <div class="flex flex-wrap items-center gap-2">@include('ats::status', ['status' => $status])
                    <span class="text-sm text-muted break-words">{{ $position }} · {{ $vacancy->project->name }}@if ($vacancy->site) · {{ $vacancy->site->name }}@endif · {{ __('ats::ats.ui.request_number', ['id' => $vacancy->manpower_request_id]) }}</span></div>
                @if ($vacancy->decision_note)<p class="mt-2 text-sm break-words">{{ $vacancy->decision_note }}</p>@endif
                @if ($vacancy->closed_reason)<p class="mt-2 text-sm break-words">{{ $vacancy->closed_reason }}</p>@endif
            </x-ui.card>
            <x-ui.card :title="__('ats::ats.ui.content')">
                @if ($canEdit)
                    <form method="POST" action="{{ route('ats.update', $vacancy) }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $version }}">
                        @include('ats::fields', ['vacancy' => $vacancy, 'max' => $remaining, 'today' => null])
                        <x-ui.button type="submit" variant="secondary" icon="check">{{ __('ats::ats.ui.save_draft') }}</x-ui.button>
                    </form>
                @else
                    <dl class="space-y-3 text-sm">
                        <div><dt class="text-muted">{{ __('ats::ats.ui.job_title') }}</dt><dd class="break-words">{{ $vacancy->title }}</dd></div>
                        <div><dt class="text-muted">{{ __('ats::ats.ui.location') }}</dt><dd class="break-words">{{ $vacancy->location }}</dd></div>
                        <div><dt class="text-muted">{{ __('ats::ats.ui.period_label') }}</dt><dd class="tabular-nums">{{ __('ats::ats.ui.period', ['from' => DateText::date($vacancy->opens_on), 'to' => DateText::date($vacancy->closes_on)]) }} · {{ __('ats::ats.ui.openings', ['count' => $vacancy->quantity]) }}</dd></div>
                        <div><dt class="text-muted">{{ __('ats::ats.ui.description') }}</dt><dd class="whitespace-pre-line break-words">{{ $vacancy->description }}</dd></div>
                        <div><dt class="text-muted">{{ __('ats::ats.ui.requirements') }}</dt><dd class="whitespace-pre-line break-words">{{ $vacancy->requirements }}</dd></div>
                    </dl>
                @endif
            </x-ui.card>
            <x-ui.button :href="route('ats.candidates', $vacancy)" variant="secondary" icon="users">{{ __('ats::ats.ui.candidates') }}</x-ui.button>
            @if ($seesApplicants)@include('car::vacancy_applications', ['vacancy' => $vacancy])@endif
        </div>
        <div class="space-y-4 xl:self-start">
            @if ($canSubmit || $canClose)
                <x-ui.card :title="__('ats::ats.ui.actions')">
                    <div class="flex flex-wrap gap-2">
                        @if ($canSubmit)
                            <form method="POST" action="{{ route('ats.submit', $vacancy) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $version }}">
                                <x-ui.button type="submit" icon="paper-airplane">{{ __('ats::ats.ui.submit') }}</x-ui.button></form>
                        @endif
                        @if ($canClose)
                            @php $key = $vacancy->getAttribute('status') === 'published' ? 'close' : 'cancel'; @endphp
                            <x-ui.modal-confirm id="close-vacancy" :name="$vacancy->number().' · '.$vacancy->title" :title="__('ats::ats.ui.'.$key.'_title')" :impact="__('ats::ats.ui.'.$key.'_impact')" :confirm-label="__('ats::ats.ui.'.$key)"
                                :action="route('ats.close', $vacancy)" variant="danger" :fields="['key' => (string) Str::uuid(), 'version' => $version]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="x-circle">{{ __('ats::ats.ui.'.$key) }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endif
                    </div>
                </x-ui.card>
            @endif
            @if ($canDecide)
                <x-ui.card :title="__('ats::ats.ui.decision')">
                    <form method="POST" action="{{ route('ats.decide', $vacancy) }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="decision" value="approve"><input type="hidden" name="version" value="{{ $version }}">
                        <x-ui.input name="note" :label="__('ats::ats.ui.note')" :value="old('note')" />
                        <x-ui.button type="submit" icon="megaphone">{{ __('ats::ats.ui.approve') }}</x-ui.button>
                    </form>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach (['return' => 'arrow-uturn-left', 'reject' => 'x-circle'] as $decision => $icon)
                            <x-ui.modal-confirm id="{{ $decision }}-vacancy" :name="$vacancy->number().' · '.$vacancy->title" :title="__('ats::ats.ui.'.$decision.'_title')" :impact="__('ats::ats.ui.'.$decision.'_impact')" :confirm-label="__('ats::ats.ui.'.$decision)"
                                :action="route('ats.decide', $vacancy)" variant="danger" :fields="['key' => (string) Str::uuid(), 'decision' => $decision, 'version' => $version]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" :icon="$icon">{{ __('ats::ats.ui.'.$decision) }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.management>
