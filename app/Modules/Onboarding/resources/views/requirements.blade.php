@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('onb::onb.ui.requirements')" :description="__('onb::onb.ui.requirements_hint')" :breadcrumbs="[['label' => __('common.nav.management.hr_administration')], ['label' => __('onb::onb.ui.title'), 'href' => route('onb.index')]]">
    @include('onb::feedback')
    <x-ui.card class="max-w-3xl">
        <form method="GET" action="{{ route('onb.requirements') }}" class="mb-4 flex flex-wrap items-end gap-3"><div class="min-w-56 flex-1"><x-ui.select name="service" :label="__('onb::onb.ui.service')" :placeholder="__('onb::onb.ui.default')">@foreach ($services as $s)<option value="{{ $s->id }}" @selected($service === $s->id)>{{ $s->name }}</option>@endforeach</x-ui.select></div><x-ui.button type="submit" variant="secondary">{{ __('common.ui.apply') }}</x-ui.button></form>
        <form method="POST" action="{{ route('onb.requirements.save') }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">@if ($service)<input type="hidden" name="service_type_id" value="{{ $service }}">@endif
            <x-ui.field :label="__('onb::onb.ui.lines')" id="requirements" :error="$errors->first('requirements') ?: null"><textarea id="requirements" name="requirements" rows="8" required class="w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft sm:text-sm">{{ old('requirements', $lines) }}</textarea></x-ui.field>
            <x-ui.button type="submit" icon="check">{{ __('onb::onb.ui.save') }}</x-ui.button></form>
    </x-ui.card>
</x-layouts.management>
