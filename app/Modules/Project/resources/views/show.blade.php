@php
    use Illuminate\Support\Str;
    $tabs = ['profile' => 'pro::pro.ui.tab_profile', 'quotas' => 'pro::pro.ui.tab_quotas', 'sites' => 'pro::pro.ui.tab_sites', 'history' => 'pro::pro.ui.tab_history'];
    $dash = '–';
    $st = $project->status;
    $draftLike = in_array($st, ['draft', 'returned', 'rejected', 'cancelled'], true);
    $unknown = $blockers['unknown'];
    $blocking = array_filter($blockers['known'], fn ($items) => $items !== []);
    $kinds = fn (array $k) => collect($k)->map(fn ($x) => __('pro::pro.blockers.'.$x))->implode(', ');
    $activeLinks = $project->sites->where('is_active', true);
    $label = $project->code.' · '.$project->name;
@endphp
<x-layouts.management :title="$project->name" :description="$project->code" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('pro::pro.ui.title'), 'href' => route('pro.index')], ['label' => $project->name]]">
    <x-nav.clients />
    @include('pro::partials_feedback')
    <div class="space-y-4">
        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">@include('pro::status', ['status' => $st])</div>
                    <p class="mt-1 text-sm text-muted">{{ $project->client?->name }} · {{ $project->serviceType?->name }} · <span class="tabular-nums">{{ \App\Support\Locale\DateText::date($project->start_date) }} – {{ \App\Support\Locale\DateText::date($project->end_date) }}</span></p>
                </div>
                @if ($canManage)
                    <div class="flex flex-wrap gap-2">
                        @if (in_array($st, ['draft', 'returned'], true))
                            <form method="POST" action="{{ route('pro.submit', $project) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" icon="paper-airplane">{{ __('pro::pro.ui.submit') }}</x-ui.button></form>
                        @elseif ($st === 'active')
                            <x-ui.modal-confirm id="pro-closing" :name="$label" :title="__('pro::pro.ui.closing_title')" :impact="__('pro::pro.ui.closing_impact')" :confirm-label="__('pro::pro.ui.start_closing')"
                                                :action="route('pro.closing', $project)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="no-symbol">{{ __('pro::pro.ui.start_closing') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @elseif ($st === 'closing' && $blocking === [])
                            <x-ui.modal-confirm id="pro-close" :name="$label" :title="__('pro::pro.ui.close_title')"
                                                :impact="$unknown ? __('pro::pro.ui.close_impact_unknown', ['kinds' => $kinds($unknown)]) : __('pro::pro.ui.close_impact')" :confirm-label="__('pro::pro.ui.close')"
                                                :action="route('pro.close', $project)" variant="danger" :fields="['key' => (string) Str::uuid()] + ($unknown ? ['acknowledge' => '1'] : [])">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="lock-closed">{{ __('pro::pro.ui.close') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endif
                    </div>
                @endif
            </div>
            @if ($st === 'in_review')<x-ui.alert variant="info" class="mt-3">{{ __('pro::pro.ui.awaiting') }}</x-ui.alert>@endif
            @if (in_array($st, ['active', 'closing'], true))
                <div class="mt-3 rounded-control bg-surface p-3 text-sm">
                    <p class="font-semibold">{{ __('pro::pro.ui.blockers_title') }}</p>
                    <ul class="mt-1 space-y-1">
                        @foreach (\App\Modules\Project\ProjectIntegrations::BLOCKER_KINDS as $kind)
                            <li>{{ __('pro::pro.blockers.'.$kind) }}:
                                @if (in_array($kind, $unknown, true))<span class="text-muted">{{ __('pro::pro.ui.not_available') }}</span>
                                @else<strong class="tabular-nums">{{ count($blockers['known'][$kind]) }}</strong>@if ($blockers['known'][$kind]) <span class="break-words">({{ collect($blockers['known'][$kind])->pluck('label')->take(5)->implode(', ') }})</span>@endif @endif</li>
                        @endforeach
                    </ul>
                    @if ($st === 'closing' && $blocking)<p class="mt-2 text-danger">{{ __('pro::pro.ui.close_blocked') }}</p>@endif
                </div>
            @endif
        </x-ui.card>

        <nav aria-label="{{ $project->name }}" class="flex gap-4 overflow-x-auto border-b border-line">
            @foreach ($tabs as $key => $text)
                <a href="{{ route('pro.show', [$project, 'tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                   @class(['inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center border-b-2 px-1 text-sm font-semibold', 'border-royal text-royal' => $tab === $key, 'border-transparent text-muted hover:text-navy' => $tab !== $key])>{{ __($text) }}</a>
            @endforeach
        </nav>

        @if ($tab === 'profile')
            <div class="grid gap-4 xl:grid-cols-2">
                <x-ui.card :title="__('pro::pro.ui.profile')" class="xl:self-start">
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-muted">{{ __('pro::pro.ui.code') }}</dt><dd><code class="text-xs">{{ $project->code }}</code></dd></div>
                        <div><dt class="text-muted">{{ __('pro::pro.ui.name') }}</dt><dd class="font-semibold break-words">{{ $project->name }}</dd></div>
                        <div><dt class="text-muted">{{ __('pro::pro.ui.client') }}</dt><dd class="break-words">{{ $project->client?->name }}</dd></div>
                        <div><dt class="text-muted">{{ __('pro::pro.ui.client_pic') }}</dt><dd class="break-words">{{ $project->client?->primaryContact()?->name ?? $dash }}</dd></div>
                        <div><dt class="text-muted">{{ __('pro::pro.ui.service') }}</dt><dd>{{ $project->serviceType?->name }} ({{ __('pro::pro.groups.'.$project->serviceType?->service_group) }})</dd></div>
                        <div><dt class="text-muted">{{ __('pro::pro.ui.pic') }}</dt><dd>{{ $project->pic?->name ?? $dash }}</dd></div>
                    </dl>
                </x-ui.card>
                @if ($canManage && ($draftLike || in_array($st, ['active', 'closing'], true)))
                    <x-ui.card :title="__('pro::pro.ui.edit')">
                        <form method="POST" action="{{ route('pro.update', $project) }}" class="space-y-3">@csrf<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($project) }}">
                            <input type="hidden" name="key" value="{{ Str::uuid() }}">
                            @if ($st !== 'closing')
                                <x-ui.input name="name" :label="__('pro::pro.ui.name')" :value="old('name', $project->name)" :required="true" />
                            @endif
                            @if ($draftLike)
                                <x-ui.select name="service_type_id" :label="__('pro::pro.ui.service')" :required="true">
                                    @foreach ($serviceTypes as $g => $types)<optgroup label="{{ __('pro::pro.groups.'.$g) }}">@foreach ($types as $t)<option value="{{ $t->id }}" @selected((int) old('service_type_id', $project->service_type_id) === $t->id)>{{ $t->name }}</option>@endforeach</optgroup>@endforeach
                                </x-ui.select>
                                <x-ui.input name="start_date" type="date" :label="__('pro::pro.ui.start_date')" :value="old('start_date', $project->start_date->toDateString())" :required="true" />
                            @endif
                            @if ($st !== 'closing')
                                <x-ui.input name="end_date" type="date" :label="__('pro::pro.ui.end_date')" :value="old('end_date', $project->end_date->toDateString())" :required="true" />
                            @endif
                            <x-ui.input name="pic_email" type="email" :label="__('pro::pro.ui.pic_email')" :value="old('pic_email', $project->pic?->email)" :hint="__('pro::pro.ui.pic_hint')" />
                            <p class="text-xs text-muted">{{ __($draftLike ? 'pro::pro.ui.edit_note_draft' : 'pro::pro.ui.edit_note_active') }}</p>
                            <x-ui.button type="submit" icon="check">{{ __('pro::pro.ui.save') }}</x-ui.button>
                        </form>
                    </x-ui.card>
                @endif
            </div>
        @elseif ($tab === 'quotas')
            <x-ui.card :title="__('pro::pro.ui.quota_current')">
                @forelse ($current as $q)
                    <p class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 text-sm last:border-0">
                        <span class="break-words">{{ $positionName($q->position_id) }} · {{ $q->site_id ? $siteName($q->site_id) : __('pro::pro.ui.all_sites') }}</span>
                        <span><strong class="text-lg tabular-nums">{{ $q->quota }}</strong> <span class="text-xs text-muted tabular-nums">{{ __('pro::pro.ui.since') }} {{ \App\Support\Locale\DateText::date($q->effective_from) }}</span></span>
                    </p>
                @empty
                    <x-ui.empty-state icon="user-group" :title="__('pro::pro.ui.quota_none_title')" :description="__('pro::pro.ui.quota_none_body')" />
                @endforelse
            </x-ui.card>
            @if ($project->quotas->isNotEmpty())
                <x-ui.card :title="__('pro::pro.ui.quota_versions')">
                    @foreach ($project->quotas->sortByDesc('id') as $q)
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-3 text-sm first:pt-0 last:border-0 last:pb-0">
                            <div class="min-w-0">
                                <p class="break-words">{{ $positionName($q->position_id) }} · {{ $q->site_id ? $siteName($q->site_id) : __('pro::pro.ui.all_sites') }} · <strong class="tabular-nums">{{ $q->quota }}</strong></p>
                                <p class="flex flex-wrap items-center gap-2 text-xs text-muted"><span class="tabular-nums">{{ __('pro::pro.ui.effective_from') }} {{ \App\Support\Locale\DateText::date($q->effective_from) }} · {{ __('pro::pro.ui.version_n', ['n' => $q->version]) }}</span> @include('pro::status', ['status' => $q->status])</p>
                                @if ($q->change_reason)<p class="text-xs break-words">{{ $q->change_reason }}</p>@endif
                            </div>
                            @if ($canManage && in_array($q->status, ['draft', 'returned'], true))
                                <form method="POST" action="{{ route('pro.quotas.submit', [$project, $q]) }}">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><x-ui.button type="submit" size="sm" icon="paper-airplane">{{ __('pro::pro.ui.submit_quota') }}</x-ui.button></form>
                            @endif
                        </div>
                    @endforeach
                </x-ui.card>
            @endif
            @if ($canManage && in_array($st, ['draft', 'in_review', 'returned', 'active'], true))
                <x-ui.card :title="__('pro::pro.ui.quota_add')">
                    @if ($positionOptions->isEmpty())
                        <x-ui.alert variant="info">{{ __('pro::pro.ui.need_position') }}</x-ui.alert>
                    @else
                        <form method="POST" action="{{ route('pro.quotas.store', $project) }}" class="grid gap-3 sm:grid-cols-2">@csrf<input type="hidden" name="version" value="{{ \App\Support\Concurrency\RecordVersion::of($project->quotas) }}">
                            <input type="hidden" name="key" value="{{ Str::uuid() }}">
                            <x-ui.select name="position_id" :label="__('pro::pro.ui.position')" :required="true" :placeholder="__('common.ui.choose')">
                                @foreach ($positionOptions as $p)<option value="{{ $p->position_id }}" @selected((int) old('position_id') === $p->position_id)>{{ $p->name }}</option>@endforeach
                            </x-ui.select>
                            <x-ui.select name="site_id" :label="__('pro::pro.ui.site')" :placeholder="__('pro::pro.ui.all_sites')">
                                @foreach ($activeLinks as $link)<option value="{{ $link->site_id }}">{{ $siteName($link->site_id) }}</option>@endforeach
                            </x-ui.select>
                            <x-ui.input name="quota" type="number" :label="__('pro::pro.ui.quota')" :value="old('quota')" :required="true" :hint="__('pro::pro.ui.quota_hint')" />
                            <x-ui.input name="effective_from" type="date" :label="__('pro::pro.ui.effective_from')" :value="old('effective_from', max(\App\Support\Time\BusinessDate::today(), $project->start_date->toDateString()))" :required="true" />
                            <div class="sm:col-span-2"><x-ui.input name="reason" :label="__('pro::pro.ui.reason')" :value="old('reason')" /></div>
                            <div class="sm:col-span-2"><x-ui.button type="submit" icon="plus">{{ __('pro::pro.ui.save_draft') }}</x-ui.button></div>
                        </form>
                    @endif
                </x-ui.card>
            @endif
        @elseif ($tab === 'sites')
            <x-ui.card :title="__('pro::pro.ui.tab_sites')">
                @if (! $directory)<x-ui.alert variant="info" class="mb-3">{{ __('pro::pro.ui.sites_unavailable') }}</x-ui.alert>@endif
                @forelse ($activeLinks as $link)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 text-sm last:border-0">
                        <span class="break-words">{{ $siteName($link->site_id) }} <span class="text-xs text-muted tabular-nums">· {{ __('pro::pro.ui.since') }} {{ \App\Support\Locale\DateText::date($link->linked_at) }}</span></span>
                        @if ($canManage && in_array($st, ['draft', 'returned', 'active'], true))
                            <x-ui.modal-confirm :id="'pro-unlink-'.$link->site_id" :name="$siteName($link->site_id)" :title="__('pro::pro.ui.unlink_title')" :impact="__('pro::pro.ui.unlink_impact')" :confirm-label="__('pro::pro.ui.unlink')"
                                                :action="route('pro.sites.unlink', [$project, $link->site_id])" variant="danger" :reason="false" :fields="['key' => (string) Str::uuid()]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" size="sm" icon="x-mark">{{ __('pro::pro.ui.unlink') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endif
                    </div>
                @empty
                    <x-ui.empty-state icon="map-pin" :title="__('pro::pro.ui.sites_none_title')" :description="__('pro::pro.ui.sites_none_body')" />
                @endforelse
            </x-ui.card>
            @if ($canManage && $directory && in_array($st, ['draft', 'returned', 'active'], true))
                <x-ui.card :title="__('pro::pro.ui.link_site')">
                    @php $free = array_diff_key($siteOptions, array_flip($activeLinks->pluck('site_id')->all())); @endphp
                    @if (! $free)
                        <x-ui.alert variant="info">{{ __('pro::pro.ui.no_free_site') }}</x-ui.alert>
                    @else
                        <form method="POST" action="{{ route('pro.sites.link', $project) }}" class="flex flex-wrap items-end gap-3">@csrf
                            <input type="hidden" name="key" value="{{ Str::uuid() }}">
                            <div class="min-w-56 flex-1"><x-ui.select name="site_id" :label="__('pro::pro.ui.site')" :required="true" :placeholder="__('common.ui.choose')">@foreach ($free as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</x-ui.select></div>
                            <x-ui.button type="submit" icon="link">{{ __('pro::pro.ui.link') }}</x-ui.button>
                        </form>
                    @endif
                </x-ui.card>
            @endif
        @else
            <x-ui.card :title="__('pro::pro.ui.tab_history')">
                @foreach ($project->changes as $c)
                    <div class="border-b border-line py-3 text-sm first:pt-0 last:border-0 last:pb-0">
                        <p><strong>{{ __('pro::pro.kind.'.$c->kind) }}</strong> <span class="text-xs text-muted tabular-nums">{{ \App\Support\Locale\DateText::dateTime($c->created_at) }} · {{ $actors[$c->actor_id] ?? $dash }}</span></p>
                        @if ($c->kind === 'status')
                            <p class="mt-1 flex flex-wrap items-center gap-2">@if (! empty($c->summary['from']))@include('pro::status', ['status' => $c->summary['from']]) →@endif @include('pro::status', ['status' => $c->summary['to']])</p>
                        @elseif ($c->kind === 'profile')
                            @foreach ($c->summary ?? [] as $field => $v)<p class="mt-1 break-words">{{ __('pro::pro.fields.'.$field) }}: {{ \App\Support\Locale\DateText::value($v['before'] ?? $dash) }} → <strong>{{ \App\Support\Locale\DateText::value($v['after'] ?? $dash) }}</strong></p>@endforeach
                        @elseif ($c->kind === 'site')
                            <p class="mt-1">{{ $siteName($c->summary['site_id']) }}: {{ __('pro::pro.ui.site_'.$c->summary['action']) }}</p>
                        @else
                            <p class="mt-1 break-words">{{ $positionName($c->summary['position_id']) }} · {{ $c->summary['site_id'] ? $siteName($c->summary['site_id']) : __('pro::pro.ui.all_sites') }} · <strong class="tabular-nums">{{ $c->summary['quota'] }}</strong> · <span class="tabular-nums">{{ \App\Support\Locale\DateText::value($c->summary['effective_from']) }}</span></p>
                        @endif
                        @if ($c->reason)<p class="mt-1 text-muted break-words">{{ $c->reason }}</p>@endif
                    </div>
                @endforeach
            </x-ui.card>
        @endif
    </div>
</x-layouts.management>
