@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('man::man.ui.add')" :description="__('man::man.ui.add_description')" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('man::man.ui.title'), 'href' => route('man.index')], ['label' => __('man::man.ui.add')]]">
    <x-nav.clients />
    @include('man::partials_feedback')
    <div class="max-w-3xl">
        @if ($destinations->isEmpty() || $positions->isEmpty())
            <x-ui.alert variant="info">{{ $destinations->isEmpty() ? __('man::man.ui.no_destination') : __('man::man.ui.no_position') }}</x-ui.alert>
        @else
            <x-ui.card>
                <form method="POST" action="{{ route('man.store') }}" class="grid gap-3 sm:grid-cols-2">@csrf
                    <input type="hidden" name="key" value="{{ Str::uuid() }}">
                    @include('man::fields', ['current' => null])
                    <div class="sm:col-span-2"><x-ui.button type="submit" icon="check">{{ __('man::man.ui.save_draft') }}</x-ui.button></div>
                </form>
            </x-ui.card>
        @endif
    </div>
</x-layouts.management>
