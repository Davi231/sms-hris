@php use Illuminate\Support\Str; @endphp
<x-layouts.career :title="__('car::car.ui.profile_title')">
    @include('car::feedback')
    <x-ui.card class="max-w-2xl">
        @if ($profile && ! $ready)<x-ui.alert variant="info" class="mb-3">{{ __('car::car.ui.consent_changed') }}</x-ui.alert>@endif
        <form method="POST" action="{{ route('car.profile.save') }}" class="space-y-3">@csrf
            <input type="hidden" name="key" value="{{ Str::uuid() }}">
            @if (request()->integer('apply'))<input type="hidden" name="back" value="{{ request()->integer('apply') }}">@endif
            <x-ui.input name="name" :label="__('car::car.ui.name')" :value="old('name', $user->name)" :required="true" maxlength="150" autocomplete="name" />
            <x-ui.input name="email_view" type="email" :label="__('car::car.ui.email')" :value="$user->email" :disabled="true" />
            <x-ui.input name="phone" type="tel" :label="__('car::car.ui.phone')" :value="old('phone', $profile?->phone)" :required="true" maxlength="30" autocomplete="tel" />
            <x-ui.input name="city" :label="__('car::car.ui.city')" :value="old('city', $profile?->city)" :required="true" maxlength="100" />
            <x-ui.input name="last_education" :label="__('car::car.ui.education')" :value="old('last_education', $profile?->last_education)" :required="true" maxlength="150" />
            <x-ui.field :label="__('car::car.ui.experience')" id="experience" :error="$errors->first('experience') ?: null">
                <textarea id="experience" name="experience" rows="4" maxlength="3000" class="w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft hover:border-royal sm:text-sm">{{ old('experience', $profile?->experience) }}</textarea>
            </x-ui.field>
            <p class="text-sm text-muted">{{ __('car::car.ui.consent_text') }}</p>
            <x-ui.checkbox name="consent" :label="__('car::car.ui.consent_label')" :required="true" />
            <div class="flex flex-wrap gap-2"><x-ui.button type="submit" icon="check">{{ __('car::car.ui.save_profile') }}</x-ui.button>
                <x-ui.button :href="route('profile.edit')" variant="secondary" icon="key">{{ __('car::car.ui.change_password') }}</x-ui.button></div>
        </form>
    </x-ui.card>
</x-layouts.career>
