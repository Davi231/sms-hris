@php
    use App\Modules\Attendance\AttendanceStatus;
    use App\Support\Concurrency\RecordVersion;
    use App\Support\Locale\DateText;
    use Illuminate\Support\Str;
    $filtered = $search !== '' || $status !== '' || $review || $filter['site_id'] > 0 || $filter['project_id'] > 0;
    $selectable = $canReview && $rows->getCollection()->contains(fn ($d) => in_array($d['record']?->state, ['open', 'complete'], true));
@endphp
<x-layouts.management :title="__('att::att.ui.title')" :description="__('att::att.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('att::att.ui.title')]]">
    <x-nav.time /><x-nav.attendance />
    @include('att::partials_feedback')
    @if ($problem)<x-ui.alert class="mb-4">{{ $problem }}</x-ui.alert>@endif

    <form method="GET" action="{{ route('att.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        @include('att::filters')
        <div class="w-48"><x-ui.select name="status" :label="__('att::att.ui.status')" :placeholder="__('common.ui.all')">@foreach (AttendanceStatus::ALL as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('att::att.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('att::att.ui.search_placeholder')" /></div>
        <x-ui.checkbox name="review" :label="__('att::att.ui.needs_review_only')" :checked="$review" />
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        @if ($filtered)<x-ui.button :href="route('att.index', ['from' => $filter['from'], 'to' => $filter['to']])" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
    </form>

    <p class="mb-3 text-sm text-muted" aria-live="polite">{{ __('att::att.ui.results', ['count' => $rows->total()]) }}</p>

    <form method="POST" action="{{ route('att.review') }}" class="space-y-3">@csrf
        <input type="hidden" name="key" value="{{ Str::uuid() }}">
        @forelse ($rows as $day)
            @php $record = $day['record']; $open = $canReview && in_array($record?->state, ['open', 'complete'], true); @endphp
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex min-w-0 items-start gap-3 text-sm">
                        @if ($open)
                            <label class="flex min-h-11 min-w-11 items-center justify-center"><input type="checkbox" name="records[{{ $record->id }}]" value="{{ RecordVersion::of($record->withoutRelations()) }}" class="size-5"><span class="sr-only">{{ __('att::att.ui.select_record', ['name' => $day['employee']->full_name]) }}</span></label>
                        @endif
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $day['employee']->full_name }}</h2>@include('att::status', ['status' => $day['status']])@if ($record)@include('att::state', ['state' => $record->state])@endif</div>
                            <p class="mt-0.5 text-muted break-words"><code class="text-xs">{{ $day['employee']->employee_number }}</code> · {{ $day['site']->name }} · <span class="tabular-nums">{{ DateText::weekday($day['date']) }}</span></p>
                            <p class="mt-0.5 flex flex-wrap gap-2">@include('att::times', ['record' => $record, 'shift' => $day['shift']])@if ($day['late'] > 0)<span class="font-semibold text-pending">{{ __('att::att.ui.late_by', ['minutes' => $day['late']]) }}</span>@endif</p>
                            @if ($record?->needs_review)<p class="mt-1 flex flex-wrap items-center gap-2 text-xs font-semibold text-danger"><x-ui.icon name="exclamation-triangle" class="size-4" />@foreach ($record->exceptions as $code)<span>{{ __('att::att.exception.'.$code) }}</span>@endforeach</p>@endif
                        </div>
                    </div>
                    @if ($record)<x-ui.button :href="route('att.show', $record)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('att::att.ui.open') }}</x-ui.button>@endif
                </div>
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="clock" :title="$filtered ? __('common.ui.empty_no_results_title') : __('att::att.ui.empty_title')" :description="$filtered ? __('common.ui.empty_no_results_body') : __('att::att.ui.empty_body')" /></x-ui.card>
        @endforelse

        @if ($selectable)
            <div class="flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
                <div class="min-w-64 flex-1"><x-ui.input name="note" :label="__('att::att.ui.review_note')" :hint="__('att::att.ui.review_note_hint')" /></div>
                <x-ui.button type="submit" name="decision" value="validate" icon="check-circle">{{ __('att::att.ui.validate') }}</x-ui.button>
                <x-ui.button type="submit" name="decision" value="reject" variant="secondary" icon="x-circle">{{ __('att::att.ui.reject') }}</x-ui.button>
            </div>
        @endif
    </form>

    @if ($rows->hasPages())
        <div class="mt-3 flex items-center justify-between text-sm">
            <x-ui.button :href="$rows->previousPageUrl()" :disabled="$rows->onFirstPage()" variant="secondary" size="sm" icon="chevron-left">{{ __('common.ui.previous') }}</x-ui.button>
            <span class="tabular-nums text-muted">{{ __('common.ui.page_of', ['page' => $rows->currentPage(), 'last' => $rows->lastPage()]) }}</span>
            <x-ui.button :href="$rows->nextPageUrl()" :disabled="! $rows->hasMorePages()" variant="secondary" size="sm">{{ __('common.ui.next') }}</x-ui.button>
        </div>
    @endif
</x-layouts.management>
