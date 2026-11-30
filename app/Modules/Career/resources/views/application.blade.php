@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.career :title="$application->reference">
    @include('car::feedback')
    <x-ui.card class="max-w-2xl">
        <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-display text-lg font-bold break-words">{{ $job['title'] }}</p>@include('car::status', ['status' => $application->getAttribute('status')])</div>
        <p class="text-sm text-muted break-words">{{ $job['position'] }} · {{ $job['location'] }}</p>
        <dl class="mt-3 space-y-2 text-sm">
            <div><dt class="text-muted">{{ __('car::car.ui.reference') }}</dt><dd class="font-semibold tabular-nums">{{ $application->reference }}</dd></div>
            <div><dt class="text-muted">{{ __('car::car.ui.sent_at') }}</dt><dd class="tabular-nums">{{ DateText::dateTime($application->submitted_at) }}</dd></div>
            <div><dt class="text-muted">{{ __('car::car.ui.cv_file') }}</dt><dd><a href="{{ $cv }}" class="inline-flex min-h-11 items-center font-semibold text-royal break-all">{{ $application->cv_name }}</a></dd></div>
            @if ($application->cover_note)<div><dt class="text-muted">{{ __('car::car.ui.cover_note') }}</dt><dd class="whitespace-pre-line break-words">{{ $application->cover_note }}</dd></div>@endif
            @if ($application->withdrawn_at)<div><dt class="text-muted">{{ __('car::car.ui.withdrawn_at') }}</dt><dd class="tabular-nums">{{ DateText::dateTime($application->withdrawn_at) }}</dd></div>@endif
        </dl>
        <div class="mt-4 flex flex-wrap gap-2">
            <x-ui.button :href="route('car.applications')" variant="secondary" icon="chevron-left">{{ __('car::car.ui.back') }}</x-ui.button>
            @if ($canWithdraw)
                <x-ui.modal-confirm id="withdraw-application" :name="$application->reference.' · '.$job['title']" :title="__('car::car.ui.withdraw_title')" :impact="__('car::car.ui.withdraw_impact')" :confirm-label="__('car::car.ui.withdraw')"
                    :action="route('car.applications.withdraw', $application)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                    <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="x-circle">{{ __('car::car.ui.withdraw') }}</x-ui.button></x-slot:trigger>
                </x-ui.modal-confirm>
            @endif
        </div>
    </x-ui.card>
    @include('ats::applicant_panel')
</x-layouts.career>
