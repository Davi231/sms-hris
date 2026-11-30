@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('ats::ats.ui.create')" :breadcrumbs="[['label' => __('common.nav.management.recruitment')], ['label' => __('ats::ats.ui.title'), 'href' => route('ats.index')], ['label' => __('ats::ats.ui.create')]]">
    @include('ats::feedback')
    @if ($requests->isEmpty())
        <x-ui.card><x-ui.empty-state icon="briefcase" :title="__('ats::ats.ui.no_request_title')" :description="__('ats::ats.ui.no_request_body')" /></x-ui.card>
    @else
        <x-ui.card class="max-w-4xl">
            <form method="POST" action="{{ route('ats.store') }}" class="space-y-3">@csrf
                <input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.select name="manpower_request_id" :label="__('ats::ats.ui.request')" :required="true" :placeholder="__('ats::ats.ui.choose_request')">
                    @foreach ($requests as $row)<option value="{{ $row['request']->id }}" @selected((int) old('manpower_request_id') === $row['request']->id)>#{{ $row['request']->id }} · {{ $positions->get($row['request']->position_id) }} · {{ $row['request']->project->name }}@if ($row['request']->site) · {{ $row['request']->site->name }}@endif · {{ __('ats::ats.ui.remaining', ['count' => $row['remaining']]) }}</option>@endforeach
                </x-ui.select>
                @include('ats::fields', ['vacancy' => null, 'max' => null])
                <x-ui.button type="submit" icon="check">{{ __('ats::ats.ui.save_draft') }}</x-ui.button>
            </form>
        </x-ui.card>
    @endif
</x-layouts.management>
