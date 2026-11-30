@php use App\Support\Concurrency\RecordVersion; use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('lev::lev.ui.balances')" :description="__('lev::lev.ui.balances_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('lev::lev.ui.balances')]]">
    <x-nav.time /><x-nav.leave />
    @include('lev::partials_feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            <form method="GET" action="{{ route('lev.balances') }}" role="search" class="flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
                <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('lev::lev.ui.search_placeholder')" /></div>
                <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
            </form>
            @forelse ($employees as $employee)
                <x-ui.card :title="$employee->full_name">
                    <p class="text-xs text-muted"><code>{{ $employee->employee_number }}</code></p>
                    @forelse ($balances->get($employee->id, collect()) as $b)
                        <div class="border-b border-line py-2 text-sm last:border-0">
                            <p><span class="font-semibold">{{ $b->type->name }}</span> · {{ __('lev::lev.ui.available', ['days' => $summaries[$b->id]['available']]) }}</p>
                            <p class="text-muted">{{ __('lev::lev.ui.balance_line', $summaries[$b->id]) }} · <span class="tabular-nums">{{ DateText::date($b->period_start) }} – {{ DateText::date($b->period_end) }}</span></p>
                            @if ($canUpdate)
                                <details>
                                    <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-semibold text-royal">{{ __('lev::lev.ui.adjust') }}</summary>
                                    <form method="POST" action="{{ route('lev.balances.adjust', $b) }}" class="mt-2 flex flex-wrap items-end gap-3">@csrf
                                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ RecordVersion::of($versions[$b->id]) }}">
                                        <div class="w-32"><x-ui.input name="days" id="days-{{ $b->id }}" type="number" :label="__('lev::lev.ui.adjust_days')" :required="true" /></div>
                                        <div class="min-w-48 flex-1"><x-ui.input name="reason" id="reason-{{ $b->id }}" :label="__('common.ui.reason')" :required="true" /></div>
                                        <x-ui.button type="submit" size="sm" icon="check">{{ __('lev::lev.ui.save') }}</x-ui.button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-muted">{{ __('lev::lev.ui.no_balance_title') }}</p>
                    @endforelse
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty-state icon="user-group" :title="$search !== '' ? __('common.ui.empty_no_results_title') : __('lev::lev.ui.employees_empty')" :description="__('lev::lev.ui.balances_description')" /></x-ui.card>
            @endforelse
            @if ($employees->hasPages())
                <div class="flex items-center justify-between text-sm">
                    <x-ui.button :href="$employees->previousPageUrl()" :disabled="$employees->onFirstPage()" variant="secondary" size="sm" icon="chevron-left">{{ __('common.ui.previous') }}</x-ui.button>
                    <span class="tabular-nums text-muted">{{ __('common.ui.page_of', ['page' => $employees->currentPage(), 'last' => $employees->lastPage()]) }}</span>
                    <x-ui.button :href="$employees->nextPageUrl()" :disabled="! $employees->hasMorePages()" variant="secondary" size="sm">{{ __('common.ui.next') }}</x-ui.button>
                </div>
            @endif
        </div>
        @if ($canUpdate)
            <x-ui.card :title="__('lev::lev.ui.grant')" class="xl:self-start">
                @if ($types->isEmpty())
                    <p class="text-sm text-muted">{{ __('lev::lev.ui.grant_needs_type') }}</p>
                @else
                    <form method="POST" action="{{ route('lev.balances.grant') }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="employee_numbers" :label="__('lev::lev.ui.employee_numbers')" :value="old('employee_numbers')" :required="true" :hint="__('lev::lev.ui.employee_numbers_hint')" />
                        <x-ui.select name="leave_type_id" :label="__('lev::lev.ui.type')" :required="true">@foreach ($types as $id => $name)<option value="{{ $id }}" @selected((int) old('leave_type_id') === (int) $id)>{{ $name }}</option>@endforeach</x-ui.select>
                        <x-ui.input name="period_start" type="date" :label="__('lev::lev.ui.period_start')" :value="old('period_start')" :required="true" />
                        <x-ui.input name="period_end" type="date" :label="__('lev::lev.ui.period_end')" :value="old('period_end')" :required="true" />
                        <x-ui.input name="days" id="grant-days" type="number" min="1" :label="__('lev::lev.ui.days')" :value="old('days')" :required="true" />
                        <x-ui.input name="reason" id="grant-reason" :label="__('common.ui.reason')" :value="old('reason')" :required="true" />
                        <x-ui.button type="submit" icon="plus">{{ __('lev::lev.ui.save') }}</x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        @endif
    </div>
</x-layouts.management>
