@php use Illuminate\Support\Str; @endphp
<x-layouts.career :title="__('car::car.ui.apply_title')">
    @include('car::feedback')
    <x-ui.card class="max-w-2xl">
        <p class="font-display text-lg font-bold break-words">{{ $job['title'] }}</p>
        <p class="mb-4 text-sm text-muted break-words">{{ $job['position'] }} · {{ $job['location'] }}</p>
        @if (! $job['open'])
            <x-ui.alert variant="info">{{ __('car::car.errors.closed') }}</x-ui.alert>
            <x-ui.button :href="route('career.public.jobs')" variant="secondary" class="mt-3">{{ __('car::car.ui.all_jobs') }}</x-ui.button>
        @elseif ($existing)
            <x-ui.alert variant="info">{{ __('car::car.errors.duplicate') }}</x-ui.alert>
            <x-ui.button :href="route('car.applications.show', $existing)" :arrow="true" class="mt-3">{{ __('car::car.ui.view_application') }}</x-ui.button>
        @elseif (! $ready)
            <x-ui.alert variant="info">{{ __('car::car.errors.profile') }}</x-ui.alert>
            <x-ui.button :href="route('car.profile', ['apply' => $job['id']])" :arrow="true" class="mt-3">{{ __('car::car.ui.complete_profile') }}</x-ui.button>
        @else
            <form method="POST" action="{{ route('car.apply.store', $job['id']) }}" enctype="multipart/form-data" class="space-y-3">@csrf
                <input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="cv" type="file" :label="__('car::car.ui.cv', ['max' => $maxMb])" :required="true" accept=".pdf,.docx,application/pdf" />
                <x-ui.field :label="__('car::car.ui.cover_note')" id="cover_note" :error="$errors->first('cover_note') ?: null">
                    <textarea id="cover_note" name="cover_note" rows="4" maxlength="2000" class="w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft hover:border-royal sm:text-sm">{{ old('cover_note') }}</textarea>
                </x-ui.field>
                <x-ui.button type="submit" variant="accent" icon="paper-airplane">{{ __('car::car.ui.send') }}</x-ui.button>
            </form>
        @endif
    </x-ui.card>
</x-layouts.career>
