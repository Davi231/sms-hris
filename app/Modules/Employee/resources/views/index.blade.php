@php
    use Illuminate\Support\Str;
    $filtered = $search !== '' || $status !== '' || $group > 0 || $unit > 0 || $site > 0;
@endphp
<x-layouts.management :title="__('emp::emp.ui.title')" :description="__('emp::emp.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.people_organization')], ['label' => __('emp::emp.ui.title')]]">
    <x-nav.people />
    @include('emp::partials_feedback')

    <form method="GET" action="{{ route('emp.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('emp::emp.ui.search_placeholder')" /></div>
        <div class="w-40">
            <x-ui.select name="status" :label="__('emp::emp.ui.status')" :placeholder="__('common.ui.all')">
                @foreach (['draft', 'validated', 'active', 'inactive'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('emp::emp.status.'.$s) }}</option>@endforeach
            </x-ui.select>
        </div>
        <div class="w-44">
            <x-ui.select name="group" :label="__('emp::emp.ui.service_group')" :placeholder="__('common.ui.all')">
                @foreach ($groups as $g)<option value="{{ $g->unit_id }}" @selected($group === $g->unit_id)>{{ $g->name }}</option>@endforeach
            </x-ui.select>
        </div>
        <div class="w-48">
            <x-ui.select name="unit" :label="__('emp::emp.ui.unit')" :placeholder="__('common.ui.all')">
                @foreach ($unitOptions as $u)<option value="{{ $u->unit_id }}" @selected($unit === $u->unit_id)>{{ $u->name }}</option>@endforeach
            </x-ui.select>
        </div>
        @if ($siteOptions || $site > 0)
            <div class="w-48">
                <x-ui.select name="site" :label="__('emp::emp.ui.site')" :placeholder="__('common.ui.all')">
                    @foreach ($siteOptions as $id => $name)<option value="{{ $id }}" @selected($site === $id)>{{ $name }}</option>@endforeach
                </x-ui.select>
            </div>
        @endif
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
            @if ($filtered)<x-ui.button :href="route('emp.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
        </div>
        @if ($canImport)<x-ui.button :href="route('emp.import')" variant="secondary" icon="arrow-up-tray" class="ml-auto">{{ __('emp::emp.ui.import') }}</x-ui.button>@endif
    </form>

    <p class="mb-3 text-sm text-muted" aria-live="polite">{{ __('emp::emp.ui.results', ['count' => $rows->total()]) }}</p>

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            @forelse ($rows as $e)
                <x-ui.card :padded="false">
                    <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-display text-base font-bold break-words">{{ $e->full_name }}</h2>
                                @include('emp::status', ['status' => $e->status])
                            </div>
                            <p class="mt-0.5 text-muted"><code class="text-xs">{{ $e->employee_number }}</code> · {{ $e->position_name }} · {{ $e->unit_name }}@if ($e->group_name) · {{ $e->group_name }}@endif</p>
                            @if (! empty($siteNames[$e->id]))<p class="mt-0.5 break-words">{{ __('emp::emp.ui.site') }}: {{ implode(', ', $siteNames[$e->id]) }}</p>@endif
                            <p class="mt-0.5 text-xs text-muted tabular-nums">{{ __('emp::emp.fields.nik') }}: {{ $e->nik_masked ?? __('emp::emp.ui.not_available') }}</p>
                        </div>
                        <x-ui.button :href="route('emp.show', $e)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('emp::emp.ui.open') }}</x-ui.button>
                    </div>
                </x-ui.card>
            @empty
                <x-ui.card>
                    <x-ui.empty-state icon="users" :title="$filtered ? __('common.ui.empty_no_results_title') : __('emp::emp.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('emp::emp.ui.empty_body')" />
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
                <x-ui.card :title="__('emp::emp.ui.add')">
                    <form method="POST" action="{{ route('emp.store') }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="full_name" :label="__('emp::emp.fields.full_name')" :value="old('full_name')" :required="true" />
                        <x-ui.input name="nik" :label="__('emp::emp.fields.nik')" :value="old('nik')" inputmode="numeric" :hint="__('emp::emp.ui.nik_hint')" />
                        <x-ui.input name="birth_date" type="date" :label="__('emp::emp.fields.birth_date')" :value="old('birth_date')" />
                        <x-ui.input name="join_date" type="date" :label="__('emp::emp.fields.join_date')" :value="old('join_date', \App\Support\Time\BusinessDate::today())" />
                        <x-ui.select name="unit_id" :label="__('emp::emp.ui.unit')" :required="true">
                            @foreach ($unitOptions as $u)<option value="{{ $u->unit_id }}" @selected((int) old('unit_id') === $u->unit_id)>{{ $u->name }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.select name="position_id" :label="__('emp::emp.ui.position')" :required="true" :hint="__('emp::emp.ui.position_hint')">
                            @foreach ($positions as $p)<option value="{{ $p->position_id }}" @selected((int) old('position_id') === $p->position_id)>{{ $p->name }} · {{ $units->get($p->unit_id)?->name }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.button type="submit" icon="plus">{{ __('emp::emp.ui.save_draft') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
            <x-ui.card><p class="text-sm text-muted">{{ __('emp::emp.ui.privacy_note') }}</p></x-ui.card>
        </div>
    </div>
</x-layouts.management>
