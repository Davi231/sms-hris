<x-layouts.management :title="__('att::att.ui.recap_title')" :description="__('att::att.ui.recap_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('att::att.ui.recap_title')]]">
    <x-nav.time /><x-nav.attendance />
    @include('att::partials_feedback')
    @if ($problem)<x-ui.alert class="mb-4">{{ $problem }}</x-ui.alert>@endif
    <form method="GET" action="{{ route('att.recap') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        @include('att::filters')
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
    </form>
    @if ($canExport && $employees !== [] && count($employees) > 0)
        <div class="mb-3 flex justify-end"><x-ui.button :href="route('att.export', array_filter(['from' => $filter['from'], 'to' => $filter['to'], 'site' => $filter['site_id'], 'project' => $filter['project_id']]))" variant="secondary" icon="arrow-down-tray">{{ __('att::att.ui.export') }}</x-ui.button></div>
    @endif
    @if (count($employees) === 0)
        <x-ui.card><x-ui.empty-state icon="chart-bar" :title="__('att::att.ui.empty_title')" :description="__('att::att.ui.empty_body')" /></x-ui.card>
    @else
        <div class="overflow-x-auto rounded-card bg-white shadow-soft">
            <table class="w-full border-collapse text-sm">
                <caption class="sr-only">{{ __('att::att.ui.recap_title') }}</caption>
                <thead><tr class="border-b border-line text-left">
                    <th scope="col" class="min-w-52 p-3">{{ __('att::att.ui.employee') }}</th>
                    @foreach (['present', 'late', 'incomplete', 'no_record', 'in_progress', 'rejected', 'leave', 'off'] as $s)<th scope="col" class="p-3 text-right">{{ __('att::att.status.'.$s) }}</th>@endforeach
                    <th scope="col" class="p-3 text-right">{{ __('att::att.ui.late_minutes') }}</th><th scope="col" class="p-3 text-right">{{ __('att::att.ui.worked_minutes') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($employees as $row)
                        <tr class="border-b border-line last:border-0">
                            <th scope="row" class="p-3 text-left font-normal"><span class="block font-semibold break-words">{{ $row['employee']->full_name }}</span><code class="text-xs text-muted">{{ $row['employee']->employee_number }}</code></th>
                            @foreach (['present', 'late', 'incomplete', 'no_record', 'in_progress', 'rejected', 'leave', 'off'] as $s)<td class="p-3 text-right tabular-nums">{{ $row['totals'][$s] ?? 0 }}</td>@endforeach
                            <td class="p-3 text-right tabular-nums">{{ $row['late_minutes'] }}</td><td class="p-3 text-right tabular-nums">{{ $row['worked_minutes'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-2 text-xs text-muted">{{ __('att::att.ui.recap_note') }}</p>
    @endif
</x-layouts.management>
