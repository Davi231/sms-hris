@php
    use App\Modules\Site\Models\Site;
    use Illuminate\Support\Str;
    $tabs = ['profile' => 'site::site.ui.tab_profile', 'location' => 'site::site.ui.tab_location', 'projects' => 'site::site.ui.tab_projects', 'history' => 'site::site.ui.tab_history'];
    $dash = '–';
    $st = $site->status;
    $label = $site->code.' · '.$site->name;
    $upcoming = $site->geofences->filter(fn ($g) => $g->effective_from->toDateString() > $site->today());
    $latest = $site->geofences->first();
@endphp
<x-layouts.management :title="$site->name" :description="$site->code" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('site::site.ui.title'), 'href' => route('site.index')], ['label' => $site->name]]">
    <x-nav.clients />
    @include('site::partials_feedback')
    <div class="space-y-4">
        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">@include('site::status', ['status' => $st])</div>
                    <p class="mt-1 text-sm text-muted break-words">{{ $site->region?->name ?? __('site::site.ui.no_region') }} · {{ $site->timezoneLabel() }} · {{ __('site::site.mode.'.($current?->mode ?? 'none')) }}</p>
                </div>
                @if ($canManage)
                    <div class="flex flex-wrap gap-2">
                        @if ($st === 'draft')
                            <x-ui.modal-confirm id="site-activate" :name="$label" :title="__('site::site.ui.activate_title')" :impact="__('site::site.ui.activate_impact')" :confirm-label="__('site::site.ui.activate')"
                                                :action="route('site.activate', $site)" variant="primary" :fields="['key' => (string) Str::uuid()]">
                                <x-slot:trigger><x-ui.button type="button" icon="check-circle">{{ __('site::site.ui.activate') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @elseif ($st === 'active')
                            <x-ui.modal-confirm id="site-deactivate" :name="$label" :title="__('site::site.ui.deactivate_title')" :impact="__('site::site.ui.deactivate_impact', $impact)" :confirm-label="__('site::site.ui.deactivate')"
                                                :action="route('site.deactivate', $site)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="no-symbol">{{ __('site::site.ui.deactivate') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endif
                    </div>
                @endif
            </div>
            @if ($st === 'inactive')<x-ui.alert variant="info" class="mt-3">{{ __('site::site.ui.inactive_note', ['date' => \App\Support\Locale\DateText::date($site->deactivated_at?->timezone($site->timezone)), 'reason' => $site->deactivation_reason]) }}</x-ui.alert>@endif
        </x-ui.card>

        <nav aria-label="{{ $site->name }}" class="flex gap-4 overflow-x-auto border-b border-line">
            @foreach ($tabs as $key => $text)
                <a href="{{ route('site.show', [$site, 'tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                   @class(['inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center border-b-2 px-1 text-sm font-semibold', 'border-royal text-royal' => $tab === $key, 'border-transparent text-muted hover:text-navy' => $tab !== $key])>{{ __($text) }}</a>
            @endforeach
        </nav>

        @if ($tab === 'profile')
            <div class="grid gap-4 xl:grid-cols-2">
                <x-ui.card :title="__('site::site.ui.profile')" class="xl:self-start">
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-muted">{{ __('site::site.ui.code') }}</dt><dd><code class="text-xs">{{ $site->code }}</code></dd></div>
                        <div><dt class="text-muted">{{ __('site::site.ui.name') }}</dt><dd class="font-semibold break-words">{{ $site->name }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-muted">{{ __('site::site.ui.address') }}</dt><dd class="break-words">{{ $site->address }}</dd></div>
                        <div><dt class="text-muted">{{ __('site::site.ui.timezone') }}</dt><dd>{{ $site->timezoneLabel() }} ({{ $site->timezone }})</dd></div>
                        <div><dt class="text-muted">{{ __('site::site.ui.region') }}</dt><dd class="break-words">{{ $site->region?->name ?? __('site::site.ui.no_region') }}</dd></div>
                        <div><dt class="text-muted">{{ __('site::site.ui.pic') }}</dt><dd class="break-words">{{ $site->pic?->name ?? $dash }}</dd></div>
                    </dl>
                </x-ui.card>
                @if ($canManage && $st !== 'inactive')
                    <x-ui.card :title="__('site::site.ui.edit')">
                        <form method="POST" action="{{ route('site.update', $site) }}" class="space-y-3">@csrf<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($site) }}">
                            <input type="hidden" name="key" value="{{ Str::uuid() }}">
                            <x-ui.input name="name" :label="__('site::site.ui.name')" :value="old('name', $site->name)" :required="true" />
                            <x-ui.input name="address" :label="__('site::site.ui.address')" :value="old('address', $site->address)" :required="true" />
                            @if ($st === 'draft')
                                <x-ui.select name="timezone" :label="__('site::site.ui.timezone')" :required="true">
                                    @foreach (Site::TIMEZONES as $tz => $short)<option value="{{ $tz }}" @selected(old('timezone', $site->timezone) === $tz)>{{ $short }} ({{ $tz }})</option>@endforeach
                                </x-ui.select>
                            @endif
                            <x-ui.select name="region_id" :label="__('site::site.ui.region')" :placeholder="($companyWide || ! $site->region_id) ? __('site::site.ui.no_region') : null">
                                @foreach ($regionOptions as $id => $name)<option value="{{ $id }}" @selected((int) old('region_id', $site->region_id) === (int) $id)>{{ $name }}</option>@endforeach
                            </x-ui.select>
                            <x-ui.input name="pic_email" type="email" :label="__('site::site.ui.pic_email')" :value="old('pic_email', $site->pic?->email)" :hint="__('site::site.ui.pic_hint')" />
                            <p class="text-xs text-muted">{{ __($st === 'draft' ? 'site::site.ui.edit_note_draft' : 'site::site.ui.edit_note_active') }}</p>
                            <x-ui.button type="submit" icon="check">{{ __('site::site.ui.save') }}</x-ui.button>
                        </form>
                    </x-ui.card>
                @endif
            </div>
        @elseif ($tab === 'location')
            <x-ui.card :title="__('site::site.ui.location_current')">
                @if ($current)
                    @include('site::location', ['fence' => $current])
                @else
                    <x-ui.empty-state icon="map-pin" :title="__('site::site.ui.location_none_title')" :description="__('site::site.ui.location_none_body')" />
                @endif
            </x-ui.card>
            @foreach ($upcoming as $fence)
                <x-ui.card :title="__('site::site.ui.location_upcoming')">@include('site::location', ['fence' => $fence])</x-ui.card>
            @endforeach
            @if ($site->geofences->isNotEmpty())
                <x-ui.card :title="__('site::site.ui.versions')">
                    @foreach ($site->geofences as $g)
                        <div class="border-b border-line py-3 text-sm first:pt-0 last:border-0 last:pb-0">
                            <p class="tabular-nums">{{ __('site::site.ui.version_n', ['n' => $g->version]) }} · {{ \App\Support\Locale\DateText::date($g->effective_from) }} – {{ \App\Support\Locale\DateText::date($g->effective_to) ?? __('site::site.ui.open_ended') }}</p>
                            <p class="break-words">{{ __('site::site.mode.'.$g->mode) }}@if ($g->mode === 'fixed') · <span class="tabular-nums">{{ $g->latitude }}, {{ $g->longitude }} · {{ __('site::site.ui.radius_value', ['radius' => $g->radius_m]) }}</span>@endif</p>
                            @if ($g->reason)<p class="text-xs text-muted break-words">{{ $g->reason }}</p>@endif
                        </div>
                    @endforeach
                </x-ui.card>
            @endif
            @if ($canManage && $st !== 'inactive')
                <x-ui.card :title="__('site::site.ui.publish_location')">
                    <form method="POST" action="{{ route('site.geofence', $site) }}" class="grid gap-3 sm:grid-cols-2" x-data="{ mode: @js(old('mode', $latest?->mode ?? 'fixed')) }">@csrf<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($site->geofences) }}">
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <div class="sm:col-span-2">
                            <x-ui.select name="mode" :label="__('site::site.ui.mode')" :required="true" x-model="mode">
                                @foreach (['fixed', 'mobile'] as $m)<option value="{{ $m }}" @selected(old('mode', $latest?->mode ?? 'fixed') === $m)>{{ __('site::site.mode.'.$m) }}</option>@endforeach
                            </x-ui.select>
                        </div>
                        <div x-show="mode === 'fixed'"><x-ui.input name="latitude" inputmode="decimal" :label="__('site::site.ui.latitude')" :value="old('latitude', $latest?->latitude)" :hint="__('site::site.ui.latitude_hint')" /></div>
                        <div x-show="mode === 'fixed'"><x-ui.input name="longitude" inputmode="decimal" :label="__('site::site.ui.longitude')" :value="old('longitude', $latest?->longitude)" :hint="__('site::site.ui.longitude_hint')" /></div>
                        <div x-show="mode === 'fixed'"><x-ui.input name="radius_m" type="number" :label="__('site::site.ui.radius_input')" :value="old('radius_m', $latest?->radius_m)" /></div>
                        <x-ui.input name="effective_from" type="date" :label="__('site::site.ui.effective_from')" :value="old('effective_from', $site->today())" :required="true" :hint="__('site::site.ui.effective_hint', ['zone' => $site->timezoneLabel()])" />
                        <div class="sm:col-span-2"><x-ui.input name="reason" :label="__('site::site.ui.reason')" :value="old('reason')" :required="$st === 'active'" /></div>
                        <p class="text-xs text-muted sm:col-span-2">{{ __($st === 'draft' ? 'site::site.ui.publish_note_draft' : 'site::site.ui.publish_note_active') }}</p>
                        <div class="sm:col-span-2"><x-ui.button type="submit" icon="check">{{ __('site::site.ui.publish_location') }}</x-ui.button></div>
                    </form>
                </x-ui.card>
            @endif
        @elseif ($tab === 'projects')
            <x-ui.card :title="__('site::site.ui.tab_projects')">
                @forelse ($projects as $p)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 text-sm last:border-0">
                        <span class="break-words">{{ $p->name }} <span class="text-xs text-muted">· <code>{{ $p->code }}</code> · {{ $p->client?->name }}</span></span>
                        <x-ui.button :href="route('pro.show', $p)" variant="secondary" size="sm" icon="arrow-right">{{ __('site::site.ui.open') }}</x-ui.button>
                    </div>
                @empty
                    @if (! $projectsScoped)
                        <x-ui.empty-state icon="briefcase" :title="__('site::site.ui.projects_none_title')" :description="__('site::site.ui.projects_none_body')" />
                    @endif
                @endforelse
                @if ($projectsScoped)<x-ui.alert variant="info" class="mt-3">{{ __('site::site.ui.projects_scoped') }}</x-ui.alert>@endif
            </x-ui.card>
        @else
            <x-ui.card :title="__('site::site.ui.tab_history')">
                @foreach ($site->changes as $c)
                    <div class="border-b border-line py-3 text-sm first:pt-0 last:border-0 last:pb-0">
                        <p><strong>{{ __('site::site.kind.'.$c->kind) }}</strong> <span class="text-xs text-muted tabular-nums">{{ \App\Support\Locale\DateText::dateTime($c->created_at, $site->timezone) }} · {{ $actors[$c->actor_id] ?? $dash }}</span></p>
                        @if ($c->kind === 'status')
                            <p class="mt-1 flex flex-wrap items-center gap-2">@if (! empty($c->summary['from']))@include('site::status', ['status' => $c->summary['from']]) →@endif @include('site::status', ['status' => $c->summary['to']])</p>
                        @elseif ($c->kind === 'profile')
                            @foreach ($c->summary ?? [] as $field => $v)<p class="mt-1 break-words">{{ __('site::site.fields.'.$field) }}: {{ $v['before'] ?? $dash }} → <strong>{{ $v['after'] ?? $dash }}</strong></p>@endforeach
                        @else
                            @php $after = $c->summary['after']; @endphp
                            <p class="mt-1 break-words">{{ __('site::site.ui.version_n', ['n' => $c->summary['version']]) }} · {{ __('site::site.mode.'.$after['mode']) }}@if ($after['mode'] === 'fixed') · <span class="tabular-nums">{{ $after['latitude'] }}, {{ $after['longitude'] }} · {{ __('site::site.ui.radius_value', ['radius' => $after['radius_m']]) }}</span>@endif · <span class="tabular-nums">{{ __('site::site.ui.effective_from') }} {{ \App\Support\Locale\DateText::value($after['effective_from']) }}</span></p>
                            @if ($c->summary['replaced'] ?? null)<p class="mt-1 text-xs text-muted tabular-nums">{{ __('site::site.ui.replaced', ['date' => \App\Support\Locale\DateText::date($c->summary['replaced']['effective_from']), 'radius' => $c->summary['replaced']['radius_m'] ?? $dash]) }}</p>@endif
                        @endif
                        @if ($c->reason)<p class="mt-1 text-muted break-words">{{ $c->reason }}</p>@endif
                    </div>
                @endforeach
            </x-ui.card>
        @endif
    </div>
</x-layouts.management>
