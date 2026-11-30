@php use App\Modules\Kpi\KpiText; use Illuminate\Support\Carbon; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('kpi::kpi.ui.assign')" :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('kpi::kpi.ui.title'), 'href' => route('kpi.index')], ['label' => __('kpi::kpi.ui.assign')]]">
    <x-nav.work />
    @include('kpi::feedback')
    @if ($templates->isEmpty())
        <x-ui.card><x-ui.empty-state icon="document-text" :title="__('kpi::kpi.ui.no_active_template')" :description="__('kpi::kpi.ui.templates_empty_body')" /></x-ui.card>
    @else
        <form method="GET" action="{{ route('kpi.assign.form') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
            <div class="min-w-56 flex-1"><x-ui.select name="template" :label="__('kpi::kpi.ui.template')" :placeholder="__('kpi::kpi.ui.choose_template')" :required="true">@foreach ($templates as $t)<option value="{{ $t->id }}" @selected($template?->id === $t->id)>{{ $t->code }} · {{ $t->activeVersion()?->name }}</option>@endforeach</x-ui.select></div>
            <div class="w-44"><x-ui.input name="period" type="month" :label="__('kpi::kpi.ui.period')" :value="$period" :required="true" /></div>
            <div class="min-w-48 flex-1"><x-ui.input name="search" type="search" :label="__('kpi::kpi.ui.find')" :value="$search" icon="magnifying-glass" :placeholder="__('kpi::kpi.ui.search_placeholder')" /></div>
            <x-ui.button type="submit" variant="secondary" :arrow="true">{{ __('kpi::kpi.ui.continue') }}</x-ui.button>
        </form>
        @if ($version)
            <form method="POST" action="{{ route('kpi.assign.store') }}" class="space-y-4">@csrf
                <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="template_id" value="{{ $template->id }}"><input type="hidden" name="period" value="{{ $period }}">
                <x-ui.card :title="__('kpi::kpi.ui.targets')">
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($version->indicators as $i)
                            <x-ui.input name="targets[{{ $i->id }}]" id="target-{{ $i->id }}" :label="$i->name.($i->unit ? ' ('.$i->unit.')' : '')" :value="old('targets.'.$i->id)" inputmode="decimal" :required="true"
                                :hint="__('kpi::kpi.ui.weight').': '.KpiText::value($i->weight).' · '.__('kpi::kpi.source.'.$i->source)" :error="$errors->first('targets.'.$i->id) ?: null" />
                        @endforeach
                        <x-ui.input name="effective_from" type="date" :label="__('kpi::kpi.ui.effective_from')" :value="old('effective_from')" :hint="__('kpi::kpi.ui.effective_hint')" />
                    </div>
                </x-ui.card>
                <x-ui.card :title="__('kpi::kpi.ui.employees')">
                    @if ($errors->has('employee_ids'))<p class="mb-2 text-sm font-semibold text-danger">{{ $errors->first('employee_ids') }}</p>@endif
                    <ul class="grid gap-x-4 sm:grid-cols-2 xl:grid-cols-3">
                        @forelse ($employees as $e)
                            <li><label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm">
                                <input type="checkbox" name="employee_ids[]" value="{{ $e->id }}" class="ui-check size-5 shrink-0 appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal disabled:opacity-60"
                                    @disabled($taken->has($e->id)) @checked(in_array((string) $e->id, array_map('strval', (array) old('employee_ids')), true))>
                                <span class="min-w-0 break-words">{{ $e->full_name }} <span class="text-muted tabular-nums">{{ $e->employee_number }}</span>@if ($taken->has($e->id)) <span class="text-muted">· {{ __('kpi::kpi.status.assigned') }}</span>@endif</span>
                            </label></li>
                        @empty
                            <li class="text-sm text-muted">{{ __('kpi::kpi.ui.no_employees') }}</li>
                        @endforelse
                    </ul>
                    @if ($more)<p class="mt-2 text-sm text-muted">{{ __('kpi::kpi.ui.employees_limit', ['count' => $limit]) }}</p>@endif
                </x-ui.card>
                <x-ui.button type="submit" icon="check">{{ __('kpi::kpi.ui.assign') }}</x-ui.button>
            </form>
        @endif
    @endif
</x-layouts.management>
