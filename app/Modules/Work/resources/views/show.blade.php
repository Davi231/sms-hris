@php use App\Support\Concurrency\RecordVersion; use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="$report->number()" :description="$report->employee->full_name.' · '.$report->templateVersion->name"
    :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('wrk::wrk.ui.title'), 'href' => route('wrk.index')], ['label' => $report->number()]]">
    <x-nav.work />
    @include('wrk::partials_feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card :title="__('wrk::wrk.ui.revision', ['number' => $shown->revision])">
                <div class="flex flex-wrap items-center gap-2">@include('wrk::status', ['status' => $report->getAttribute('status')])
                    <span class="text-sm text-muted break-words tabular-nums">{{ $report->employee->employee_number }} · {{ $report->site->name }} · {{ $report->project->name }} · {{ DateText::date($report->work_date) }} · {{ __('wrk::wrk.ui.template_version', ['number' => $report->templateVersion->version]) }}</span></div>
                @if ($shown->revision !== $report->revision)<p class="mt-2 text-sm font-semibold">{{ __('wrk::wrk.ui.old_revision') }}</p>@endif
                @include('wrk::answers', ['fields' => $report->templateVersion->fields, 'version' => $shown])
            </x-ui.card>
        </div>
        <div class="space-y-4 xl:self-start">
            @if ($canReview)
                @php $version = RecordVersion::of($report->withoutRelations(), $report->current()); @endphp
                <x-ui.card :title="__('wrk::wrk.ui.review')">
                    <form method="POST" action="{{ route('wrk.review', $report) }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="decision" value="approve"><input type="hidden" name="version" value="{{ $version }}">
                        <x-ui.input name="note" :label="__('wrk::wrk.ui.review_note')" :value="old('note')" />
                        <x-ui.button type="submit" icon="check-badge">{{ __('wrk::wrk.ui.approve') }}</x-ui.button>
                    </form>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach (['return' => 'arrow-uturn-left', 'reject' => 'x-circle'] as $decision => $icon)
                            <x-ui.modal-confirm id="{{ $decision }}-report" :name="$report->number().' · '.$report->employee->full_name" :title="__('wrk::wrk.ui.'.$decision.'_title')" :impact="__('wrk::wrk.ui.'.$decision.'_impact')" :confirm-label="__('wrk::wrk.ui.'.$decision)"
                                :action="route('wrk.review', $report)" variant="danger" :fields="['key' => (string) Str::uuid(), 'decision' => $decision, 'version' => $version]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" :icon="$icon">{{ __('wrk::wrk.ui.'.$decision) }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif
            <x-ui.card :title="__('wrk::wrk.ui.history')">
                @foreach ($report->versions->sortByDesc('revision') as $v)
                    <div class="border-b border-line py-3 text-sm last:border-0">
                        <div class="flex flex-wrap items-center justify-between gap-2"><a href="{{ route('wrk.show', ['report' => $report, 'revision' => $v->revision]) }}" class="inline-flex min-h-11 items-center font-semibold text-royal">{{ __('wrk::wrk.ui.revision', ['number' => $v->revision]) }}</a>@include('wrk::status', ['status' => $v->status])</div>
                        <p class="text-muted tabular-nums">{{ $v->submitted_at ? __('wrk::wrk.ui.sent_at', ['date' => DateText::dateTime($v->submitted_at, $report->site->timezone)]) : __('wrk::wrk.ui.not_sent') }}</p>
                        @if ($v->decided_at)<p class="text-muted break-words">{{ $deciders->get($v->decided_by, '–') }} · {{ DateText::dateTime($v->decided_at, $report->site->timezone) }}@if ($v->decision_note) · {{ $v->decision_note }}@endif</p>@endif
                    </div>
                @endforeach
            </x-ui.card>
        </div>
    </div>
</x-layouts.management>
