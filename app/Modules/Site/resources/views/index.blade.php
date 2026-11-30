@php
    use App\Modules\Site\Models\Site;
    use Illuminate\Support\Str;
    $filtered = $search !== '' || $status !== '' || $mode !== '' || $timezone !== '' || $region > 0;
@endphp
<x-layouts.management :title="__('site::site.ui.title')" :description="__('site::site.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('site::site.ui.title')]]">
    <x-nav.clients />
    @include('site::partials_feedback')

    <form method="GET" action="{{ route('site.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('site::site.ui.search_placeholder')" /></div>
        <div class="w-44">
            <x-ui.select name="region" :label="__('site::site.ui.region')" :placeholder="__('common.ui.all')">
                @foreach ($regionFilter as $id => $name)<option value="{{ $id }}" @selected($region === (int) $id)>{{ $name }}</option>@endforeach
            </x-ui.select>
        </div>
        <div class="w-40">
            <x-ui.select name="timezone" :label="__('site::site.ui.timezone')" :placeholder="__('common.ui.all')">
                @foreach (Site::TIMEZONES as $tz => $short)<option value="{{ $tz }}" @selected($timezone === $tz)>{{ $short }}</option>@endforeach
            </x-ui.select>
        </div>
        <div class="w-44">
            <x-ui.select name="mode" :label="__('site::site.ui.mode')" :placeholder="__('common.ui.all')">
                @foreach (['fixed', 'mobile'] as $m)<option value="{{ $m }}" @selected($mode === $m)>{{ __('site::site.mode.'.$m) }}</option>@endforeach
            </x-ui.select>
        </div>
        <div class="w-40">
            <x-ui.select name="status" :label="__('site::site.ui.status')" :placeholder="__('common.ui.all')">
                @foreach (['draft', 'active', 'inactive'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('site::site.status.'.$s) }}</option>@endforeach
            </x-ui.select>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
            @if ($filtered)<x-ui.button :href="route('site.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
        </div>
    </form>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted" aria-live="polite">{{ __('site::site.ui.results', ['count' => $rows->total()]) }}</p>
        <x-ui.button :href="route('site.regions')" variant="secondary" size="sm" icon="map">{{ __('site::site.ui.manage_regions') }}</x-ui.button>
    </div>

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            @forelse ($rows as $s)
                @php $fence = $fences[$s->id]; @endphp
                <x-ui.card :padded="false">
                    <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-display text-base font-bold break-words">{{ $s->name }}</h2>
                                @include('site::status', ['status' => $s->status])
                            </div>
                            <p class="mt-0.5 text-muted break-words"><code class="text-xs">{{ $s->code }}</code> · {{ $s->region?->name ?? __('site::site.ui.no_region') }} · {{ $s->timezoneLabel() }}</p>
                            <p class="mt-0.5 break-words">{{ $s->address }}</p>
                            <p class="mt-0.5 text-xs text-muted">{{ __('site::site.mode.'.($fence?->mode ?? 'none')) }}@if ($fence?->mode === 'fixed') · <span class="tabular-nums">{{ __('site::site.ui.radius_value', ['radius' => $fence->radius_m]) }}</span>@endif @if ($s->pic) · {{ __('site::site.ui.pic') }}: {{ $s->pic->name }}@endif</p>
                        </div>
                        <x-ui.button :href="route('site.show', $s)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('site::site.ui.open') }}</x-ui.button>
                    </div>
                </x-ui.card>
            @empty
                <x-ui.card>
                    <x-ui.empty-state icon="map-pin" :title="$filtered ? __('common.ui.empty_no_results_title') : __('site::site.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('site::site.ui.empty_body')" />
                </x-ui.card>
            @endforelse

            @if ($rows->hasPages())
                <div class="flex items-center justify-between text-sm">
                    <x-ui.button :href="$rows->previousPageUrl()" :disabled="$rows->onFirstPage()" variant="secondary" size="sm" icon="chevron-left">{{ __('common.ui.previous') }}</x-ui.button>
                    <span class="tabular-nums text-muted">{{ __('common.ui.page_of', ['page' => $rows->currentPage(), 'last' => $rows->lastPage()]) }}</span>
                    <x-ui.button :href="$rows->nextPageUrl()" :disabled="! $rows->hasMorePages()" variant="secondary" size="sm">{{ __('common.ui.next') }}</x-ui.button>
                </div>
            @endif
        </div>

        <div class="space-y-4 xl:self-start">
            @if ($canCreate)
                <x-ui.card :title="__('site::site.ui.add')">
                    <form method="POST" action="{{ route('site.store') }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="code" :label="__('site::site.ui.code')" :value="old('code')" :required="true" :hint="__('site::site.ui.code_hint')" />
                        <x-ui.input name="name" :label="__('site::site.ui.name')" :value="old('name')" :required="true" />
                        <x-ui.input name="address" :label="__('site::site.ui.address')" :value="old('address')" :required="true" />
                        <x-ui.select name="timezone" :label="__('site::site.ui.timezone')" :required="true" :placeholder="__('common.ui.choose')">
                            @foreach (Site::TIMEZONES as $tz => $short)<option value="{{ $tz }}" @selected(old('timezone') === $tz)>{{ $short }} ({{ $tz }})</option>@endforeach
                        </x-ui.select>
                        <x-ui.select name="region_id" :label="__('site::site.ui.region')" :required="! $companyWide" :placeholder="$companyWide ? __('site::site.ui.no_region') : __('common.ui.choose')">
                            @foreach ($createRegions as $id => $name)<option value="{{ $id }}" @selected((int) old('region_id') === (int) $id)>{{ $name }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.input name="pic_email" type="email" :label="__('site::site.ui.pic_email')" :value="old('pic_email')" :hint="__('site::site.ui.pic_hint')" />
                        <x-ui.button type="submit" icon="plus">{{ __('site::site.ui.save_draft') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
            <x-ui.card><p class="text-sm text-muted">{{ __('site::site.ui.rule_note') }}</p></x-ui.card>
        </div>
    </div>
</x-layouts.management>
