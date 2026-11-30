@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('site::site.ui.regions_title')" :description="__('site::site.ui.regions_description')" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('site::site.ui.title'), 'href' => route('site.index')], ['label' => __('site::site.ui.regions_title')]]">
    <x-nav.clients />
    @include('site::partials_feedback')

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            @forelse ($regions as $region)
                <x-ui.card>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="font-display text-base font-bold break-words">{{ $region->name }}</h2>
                        <x-ui.status-chip :status="$region->is_active ? 'approved' : 'rejected'" :label="__('site::site.status.'.($region->is_active ? 'active' : 'inactive'))" />
                    </div>
                    <p class="mt-0.5 text-sm text-muted"><code class="text-xs">{{ $region->code }}</code> · {{ __('site::site.ui.region_sites', ['count' => $region->sites_count]) }}</p>
                    @if ($canManage)
                        <form method="POST" action="{{ route('site.regions.update', $region) }}" class="mt-3 flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($region) }}">
                            <input type="hidden" name="key" value="{{ Str::uuid() }}">
                            <div class="min-w-48 flex-1"><x-ui.input name="name" :id="'region-name-'.$region->id" :label="__('site::site.ui.name')" :value="$region->name" :required="true" /></div>
                            <div class="w-40">
                                <x-ui.select name="is_active" :id="'region-active-'.$region->id" :label="__('site::site.ui.status')">
                                    <option value="1" @selected($region->is_active)>{{ __('site::site.status.active') }}</option>
                                    <option value="0" @selected(! $region->is_active)>{{ __('site::site.status.inactive') }}</option>
                                </x-ui.select>
                            </div>
                            <x-ui.button type="submit" variant="secondary" icon="check">{{ __('site::site.ui.save') }}</x-ui.button>
                        </form>
                    @endif
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty-state icon="map" :title="__('site::site.ui.regions_empty_title')" :description="__('site::site.ui.regions_empty_body')" /></x-ui.card>
            @endforelse
        </div>

        <div class="space-y-4 xl:self-start">
            @if ($canManage)
                <x-ui.card :title="__('site::site.ui.add_region')">
                    <form method="POST" action="{{ route('site.regions.store') }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="code" :label="__('site::site.ui.code')" :value="old('code')" :required="true" :hint="__('site::site.ui.code_hint')" />
                        <x-ui.input name="name" id="region-new-name" :label="__('site::site.ui.name')" :value="old('name')" :required="true" />
                        <x-ui.button type="submit" icon="plus">{{ __('site::site.ui.add_region') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
            <x-ui.card><p class="text-sm text-muted">{{ __('site::site.ui.regions_note') }}</p></x-ui.card>
        </div>
    </div>
</x-layouts.management>
