@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('ats::ats.ui.stages')" :description="__('ats::ats.ui.stages_description')" :breadcrumbs="[['label' => __('common.nav.management.recruitment')], ['label' => __('ats::ats.ui.stages')]]">
    @include('ats::feedback')
    <x-ui.card class="max-w-2xl">
        <form method="GET" action="{{ route('ats.stages') }}" class="mb-4 flex flex-wrap items-end gap-3">
            <div class="min-w-56 flex-1"><x-ui.select name="service" :label="__('ats::ats.ui.service')" :placeholder="__('ats::ats.ui.default_stages')">@foreach ($services as $s)<option value="{{ $s->id }}" @selected($service === $s->id)>{{ $s->name }}</option>@endforeach</x-ui.select></div>
            <x-ui.button type="submit" variant="secondary">{{ __('common.ui.apply') }}</x-ui.button></form>
        <form method="POST" action="{{ route('ats.stages.save') }}" class="space-y-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">@if ($service)<input type="hidden" name="service_type_id" value="{{ $service }}">@endif
            <x-ui.field :label="__('ats::ats.ui.stage_lines')" id="stages" :error="$errors->first('stages') ?: null"><textarea id="stages" name="stages" rows="8" required class="w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft sm:text-sm">{{ old('stages', $lines) }}</textarea></x-ui.field>
            <x-ui.button type="submit" icon="check">{{ __('ats::ats.ui.save_stages') }}</x-ui.button></form>
    </x-ui.card>
</x-layouts.management>
