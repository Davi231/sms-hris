@php use App\Support\Locale\DateText; @endphp
<x-layouts.management :title="__('frm::frm.ui.applicable_title')" :description="__('frm::frm.ui.applicable_description')"
    :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('frm::frm.ui.title'), 'href' => route('frm.index')], ['label' => __('frm::frm.ui.applicable_title')]]">
    <x-nav.work />
    <form method="GET" action="{{ route('frm.applicable') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="w-60"><x-ui.input name="number" :label="__('frm::frm.ui.employee_number')" :value="$number" :required="true" /></div>
        <div class="w-48"><x-ui.input name="date" type="date" :label="__('frm::frm.ui.date')" :value="$date" :required="true" /></div>
        <x-ui.button type="submit" variant="secondary" icon="magnifying-glass">{{ __('frm::frm.ui.find') }}</x-ui.button>
    </form>
    @if ($unknown)<x-ui.alert class="mb-4">{{ __('frm::frm.errors.unknown_employee') }}</x-ui.alert>@endif
    @if ($employee)
        <x-ui.card :title="$employee->employee_number.' · '.$employee->full_name">
            <p class="mb-2 text-sm text-muted" aria-live="polite">{{ __('frm::frm.ui.applicable_on', ['date' => DateText::date($date), 'count' => $results->count()]) }}</p>
            @forelse ($results as $row)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-3 text-sm last:border-0">
                    <div class="min-w-0"><p class="font-semibold break-words">{{ $row['template']->code }} · {{ $row['version']->name }}</p>
                        <p class="text-muted">{{ __('frm::frm.level.'.$row['level']) }} · {{ __('frm::frm.ui.live_version', ['version' => $row['version']->version]) }}</p></div>
                    <x-ui.button :href="route('frm.show', $row['template'])" variant="secondary" size="sm" icon="arrow-right">{{ __('frm::frm.ui.open') }}</x-ui.button>
                </div>
            @empty
                <x-ui.empty-state icon="document-magnifying-glass" :title="__('frm::frm.ui.applicable_none')" :description="__('frm::frm.ui.applicable_none_body')" />
            @endforelse
        </x-ui.card>
    @endif
</x-layouts.management>
