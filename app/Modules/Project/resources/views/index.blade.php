@php
    use Illuminate\Support\Str;
    $filtered = $search !== '' || $status !== '' || $client > 0 || $service > 0 || $site > 0 || $on !== '';
@endphp
<x-layouts.management :title="__('pro::pro.ui.title')" :description="__('pro::pro.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.clients_projects')], ['label' => __('pro::pro.ui.title')]]">
    <x-nav.clients />
    @include('pro::partials_feedback')

    <form method="GET" action="{{ route('pro.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('pro::pro.ui.search_placeholder')" /></div>
        <div class="w-44">
            <x-ui.select name="client" :label="__('pro::pro.ui.client')" :placeholder="__('common.ui.all')">
                @foreach ($clients as $id => $name)<option value="{{ $id }}" @selected($client === (int) $id)>{{ $name }}</option>@endforeach
            </x-ui.select>
        </div>
        <div class="w-48">
            <x-ui.select name="service" :label="__('pro::pro.ui.service')" :placeholder="__('common.ui.all')">
                @foreach ($serviceFilter as $g => $types)<optgroup label="{{ __('pro::pro.groups.'.$g) }}">@foreach ($types as $t)<option value="{{ $t->id }}" @selected($service === $t->id)>{{ $t->name }}</option>@endforeach</optgroup>@endforeach
            </x-ui.select>
        </div>
        <div class="w-44">
            <x-ui.select name="status" :label="__('pro::pro.ui.status')" :placeholder="__('common.ui.all')">
                @foreach (['draft', 'in_review', 'returned', 'rejected', 'active', 'closing', 'closed'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('pro::pro.status.'.$s) }}</option>@endforeach
            </x-ui.select>
        </div>
        @if ($siteFilter)
            <div class="w-48">
                <x-ui.select name="site" :label="__('pro::pro.ui.site')" :placeholder="__('common.ui.all')">
                    @foreach ($siteFilter as $id => $name)<option value="{{ $id }}" @selected($site === (int) $id)>{{ $name }}</option>@endforeach
                </x-ui.select>
            </div>
        @endif
        <div class="w-44"><x-ui.input name="on" type="date" :label="__('pro::pro.ui.running_on')" :value="$on" /></div>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
            @if ($filtered)<x-ui.button :href="route('pro.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
        </div>
    </form>

    <p class="mb-3 text-sm text-muted" aria-live="polite">{{ __('pro::pro.ui.results', ['count' => $rows->total()]) }}</p>

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            @forelse ($rows as $p)
                <x-ui.card :padded="false">
                    <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-display text-base font-bold break-words">{{ $p->name }}</h2>
                                @include('pro::status', ['status' => $p->status])
                            </div>
                            <p class="mt-0.5 text-muted"><code class="text-xs">{{ $p->code }}</code> · {{ $p->client?->name }} · {{ $p->serviceType?->name }}</p>
                            <p class="mt-0.5 text-xs text-muted tabular-nums">{{ \App\Support\Locale\DateText::date($p->start_date) }} – {{ \App\Support\Locale\DateText::date($p->end_date) }}@if ($p->pic) · {{ __('pro::pro.ui.pic') }}: {{ $p->pic->name }}@endif</p>
                            <p class="mt-1 break-words">{{ __('pro::pro.ui.needs') }}:
                                @if ($needs[$p->id])
                                    {{ collect($needs[$p->id])->take(3)->map(fn ($n) => $n['position'].' '.$n['quota'])->implode(', ') }}@if (count($needs[$p->id]) > 3) {{ __('pro::pro.ui.needs_more', ['count' => count($needs[$p->id]) - 3]) }}@endif
                                @else
                                    <span class="text-muted">{{ __('pro::pro.ui.needs_none') }}</span>
                                @endif
                            </p>
                        </div>
                        <x-ui.button :href="route('pro.show', $p)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('pro::pro.ui.open') }}</x-ui.button>
                    </div>
                </x-ui.card>
            @empty
                <x-ui.card>
                    <x-ui.empty-state icon="briefcase" :title="$filtered ? __('common.ui.empty_no_results_title') : __('pro::pro.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('pro::pro.ui.empty_body')" />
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
                <x-ui.card :title="__('pro::pro.ui.add')">
                    @if ($activeClients->isEmpty() || $serviceTypes->isEmpty())
                        <x-ui.alert variant="info">{{ $activeClients->isEmpty() ? __('pro::pro.ui.need_client') : __('pro::pro.ui.need_service') }}</x-ui.alert>
                    @else
                        <form method="POST" action="{{ route('pro.store') }}" class="space-y-3">@csrf
                            <input type="hidden" name="key" value="{{ Str::uuid() }}">
                            <x-ui.input name="code" :label="__('pro::pro.ui.code')" :value="old('code')" :required="true" :hint="__('pro::pro.ui.code_hint')" />
                            <x-ui.input name="name" :label="__('pro::pro.ui.name')" :value="old('name')" :required="true" />
                            <x-ui.select name="client_id" :label="__('pro::pro.ui.client')" :required="true" :placeholder="__('common.ui.choose')">
                                @foreach ($activeClients as $id => $name)<option value="{{ $id }}" @selected((int) old('client_id') === (int) $id)>{{ $name }}</option>@endforeach
                            </x-ui.select>
                            <x-ui.select name="service_type_id" :label="__('pro::pro.ui.service')" :required="true" :placeholder="__('common.ui.choose')">
                                @foreach ($serviceTypes as $g => $types)<optgroup label="{{ __('pro::pro.groups.'.$g) }}">@foreach ($types as $t)<option value="{{ $t->id }}" @selected((int) old('service_type_id') === $t->id)>{{ $t->name }}</option>@endforeach</optgroup>@endforeach
                            </x-ui.select>
                            <x-ui.input name="start_date" type="date" :label="__('pro::pro.ui.start_date')" :value="old('start_date')" :required="true" />
                            <x-ui.input name="end_date" type="date" :label="__('pro::pro.ui.end_date')" :value="old('end_date')" :required="true" />
                            <x-ui.input name="pic_email" type="email" :label="__('pro::pro.ui.pic_email')" :value="old('pic_email')" :hint="__('pro::pro.ui.pic_hint')" />
                            <x-ui.button type="submit" icon="plus">{{ __('pro::pro.ui.save_draft') }}</x-ui.button>
                        </form>
                    @endif
                </x-ui.card>
            @endif
            <x-ui.card><p class="text-sm text-muted">{{ __('pro::pro.ui.rule_note') }}</p></x-ui.card>
        </div>
    </div>
</x-layouts.management>
