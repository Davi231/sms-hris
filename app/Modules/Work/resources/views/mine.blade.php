@php use App\Support\Locale\DateText; @endphp
{{-- UI-WRK-01 portal Employee. --}}
<x-layouts.employee :title="__('wrk::wrk.ui.mine_title')">
    @include('wrk::partials_feedback')
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('wrk::wrk.ui.unlinked_title')" :description="__('wrk::wrk.ui.unlinked_body')" /></x-ui.card>
    @else
        <nav aria-label="{{ __('wrk::wrk.ui.work_date') }}" class="mb-3 flex gap-2">
            @foreach ($days as $day)
                <a href="{{ route('wrk.mine', ['date' => $day]) }}" @if ($day === $date) aria-current="page" @endif
                   @class(['inline-flex min-h-11 flex-1 items-center justify-center rounded-pill px-3 text-sm font-semibold', 'bg-royal text-white' => $day === $date, 'bg-light text-royal' => $day !== $date])>{{ DateText::weekday($day) }}</a>
            @endforeach
        </nav>
        <ul class="space-y-2">
            @forelse ($forms as $row)
                @php $report = $existing->get($row['template']->id); @endphp
                <li class="rounded-card bg-white p-4 shadow-soft">
                    <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-display font-bold break-words">{{ $row['version']->name }}</p>@include('wrk::status', ['status' => $report?->getAttribute('status') ?? 'empty'])</div>
                    <x-ui.button :href="$report ? route('wrk.mine.show', $report) : route('wrk.mine.form', ['template' => $row['template']->id, 'date' => $date])" :variant="$report && ! in_array($report->getAttribute('status'), ['draft', 'returned'], true) ? 'secondary' : 'primary'" :arrow="true" class="mt-3 w-full justify-center">
                        {{ __($report === null ? 'wrk::wrk.ui.fill' : (in_array($report->getAttribute('status'), ['draft', 'returned'], true) ? 'wrk::wrk.ui.continue' : 'wrk::wrk.ui.view')) }}
                    </x-ui.button>
                </li>
            @empty
                <li><x-ui.card><x-ui.empty-state icon="document-text" :title="__('wrk::wrk.ui.no_form_title')" :description="__('wrk::wrk.ui.no_form_body')" /></x-ui.card></li>
            @endforelse
        </ul>

        <h2 class="mb-2 mt-5 font-display text-lg font-bold">{{ __('wrk::wrk.ui.recent') }}</h2>
        <ul class="space-y-2">
            @forelse ($recent as $r)
                <li><a href="{{ route('wrk.mine.show', $r) }}" class="flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft">
                    <span class="min-w-0"><span class="block font-semibold break-words">{{ $r->templateVersion->name }}</span><span class="text-muted tabular-nums">{{ $r->number() }} · {{ DateText::date($r->work_date) }}</span></span>
                    @include('wrk::status', ['status' => $r->getAttribute('status')])</a></li>
            @empty
                <li><x-ui.card><x-ui.empty-state icon="clipboard-document-list" :title="__('wrk::wrk.ui.recent_empty')" :description="__('wrk::wrk.ui.recent_empty_body')" /></x-ui.card></li>
            @endforelse
        </ul>
    @endif
</x-layouts.employee>
