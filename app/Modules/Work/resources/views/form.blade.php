@php use App\Modules\Work\Models\WorkReport; use App\Support\Concurrency\RecordVersion; use App\Support\Locale\DateText; use Illuminate\Support\Str;
    $editable = $report === null || in_array($report->getAttribute('status'), WorkReport::EDITABLE, true); @endphp
<x-layouts.employee :title="$formVersion->name">
    @include('wrk::partials_feedback')
    <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
        @include('wrk::status', ['status' => $report?->getAttribute('status') ?? 'empty'])
        <span class="text-muted tabular-nums">{{ DateText::date($date) }}@if ($report) · {{ $report->number() }} · {{ $report->site->name }}@if ($report->revision > 1) · {{ __('wrk::wrk.ui.revision', ['number' => $report->revision]) }}@endif @endif</span>
    </div>
    @if ($report?->decision_note)<x-ui.alert variant="info" class="mb-3">{{ __('wrk::wrk.ui.review_note') }}: {{ $report->decision_note }}</x-ui.alert>@endif

    @if ($editable)
        <form method="POST" action="{{ $report ? route('wrk.mine.update', $report) : route('wrk.mine.store') }}" enctype="multipart/form-data" class="space-y-3">@csrf
            <input type="hidden" name="key" value="{{ Str::uuid() }}">
            @if ($report)
                <input type="hidden" name="version" value="{{ RecordVersion::of($report->withoutRelations(), $version->withoutRelations()) }}">
            @else
                <input type="hidden" name="template_id" value="{{ $templateId }}"><input type="hidden" name="work_date" value="{{ $date }}">
            @endif
            @include('wrk::inputs', ['fields' => $formVersion->fields, 'answers' => $version?->answers ?? [], 'photos' => $version?->photos ?? collect()])
            <p class="text-xs text-muted">{{ __('wrk::wrk.ui.submit_hint') }}</p>
            {{-- Enter pada isian = simpan draf, bukan kirim. --}}
            <x-ui.button type="submit" name="intent" value="save" variant="secondary" icon="bookmark" class="w-full justify-center">{{ __('wrk::wrk.ui.save_draft') }}</x-ui.button>
            <x-ui.button type="submit" name="intent" value="submit" icon="paper-airplane" class="w-full justify-center">{{ __('wrk::wrk.ui.send') }}</x-ui.button>
        </form>
    @else
        <x-ui.card>@include('wrk::answers', ['fields' => $formVersion->fields, 'version' => $version])</x-ui.card>
    @endif
    <x-ui.button :href="route('wrk.mine', ['date' => $date])" variant="secondary" icon="arrow-left" class="mt-3 w-full justify-center">{{ __('wrk::wrk.ui.back') }}</x-ui.button>
</x-layouts.employee>
