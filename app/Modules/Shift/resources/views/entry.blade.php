@php
    use App\Support\Locale\DateText;
    use Illuminate\Support\Str;
    $current = $draft ?? $live;
    $canEdit = $writable->isNotEmpty() && $draft?->state !== 'in_review';
    $kind = old('kind', $current?->kind === 'none' ? 'shift' : ($current?->kind ?? 'shift'));
    $chosen = (int) old('template_id', $templates->first(fn ($t) => $t['code'] === $current?->shift_code)['id'] ?? 0);
@endphp
<x-layouts.management :title="$employee->full_name" :description="$employee->employee_number.' · '.DateText::date($date)"
    :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('shf::shf.ui.title'), 'href' => route('shf.index', ['from' => $date])], ['label' => $employee->full_name]]">
    <x-nav.time />
    @include('shf::partials_feedback')

    @if ($past)<x-ui.alert variant="info" class="mb-4">{{ __('shf::shf.ui.past_note') }}</x-ui.alert>@endif

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <x-ui.card :title="__('shf::shf.ui.current')">
                @if ($live)<div class="flex flex-wrap items-center gap-2 text-sm">@include('shf::summary', ['entry' => $live]) @include('shf::state', ['state' => 'published']) <span class="text-xs text-muted">{{ $live->site->name }} · {{ $live->site->timezoneLabel() }}</span></div>@endif
                @if ($draft)
                    <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">@include('shf::summary', ['entry' => $draft]) @include('shf::state', ['state' => $draft->state]) <span class="text-xs text-muted">{{ $draft->site->name }} · {{ $draft->site->timezoneLabel() }}</span></div>
                    @if ($problems !== [])<x-ui.alert class="mt-3" :title="__('shf::shf.ui.has_conflict')"><ul class="list-disc pl-5">@foreach ($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul></x-ui.alert>@endif
                    @if ($draft->state === 'draft' && $writable->isNotEmpty())
                        <form method="POST" action="{{ route('shf.entry.discard', $draft) }}" class="mt-3">@csrf
                            <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $version }}">
                            <x-ui.button type="submit" variant="secondary" size="sm" icon="trash">{{ __('shf::shf.ui.discard') }}</x-ui.button>
                        </form>
                    @endif
                @endif
                @if (! $live && ! $draft)<x-ui.empty-state icon="calendar-days" :title="__('shf::shf.ui.unscheduled')" :description="__('shf::shf.ui.unscheduled_body')" />@endif
            </x-ui.card>

            <x-ui.card :title="__('shf::shf.ui.history')">
                @forelse ($history as $row)
                    <div class="flex flex-wrap items-center gap-2 border-b border-line py-2 text-sm last:border-0">
                        <span class="text-xs text-muted tabular-nums">{{ __('shf::shf.ui.revision', ['number' => $row->revision]) }}</span>
                        @include('shf::summary', ['entry' => $row]) @include('shf::state', ['state' => $row->state])
                        <span class="text-xs text-muted">{{ __('shf::shf.source.'.$row->source) }}@if ($row->published_at) · {{ DateText::dateTime($row->published_at, $row->timezone) }}@endif</span>
                    </div>
                @empty
                    <p class="text-sm text-muted">{{ __('shf::shf.ui.history_empty') }}</p>
                @endforelse
            </x-ui.card>
        </div>

        <div class="space-y-4 xl:self-start">
            @if ($canEdit)
                <x-ui.card :title="__('shf::shf.ui.edit_cell')">
                    <form method="POST" action="{{ route('shf.entry.save') }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $version }}">
                        <input type="hidden" name="employee_id" value="{{ $employee->id }}"><input type="hidden" name="work_date" value="{{ $date }}">
                        <x-ui.select name="assignment_id" :label="__('shf::shf.ui.placement')" :required="true">
                            @foreach ($writable as $p)<option value="{{ $p->id }}" @selected((int) old('assignment_id', $current?->assignment_id) === $p->id)>{{ $p->project->name }} · {{ $p->site->name }} ({{ $p->site->timezoneLabel() }})</option>@endforeach
                        </x-ui.select>
                        <x-ui.select name="kind" :label="__('shf::shf.ui.kind')" :required="true">
                            @foreach (['shift', 'off', ...($live && $live->kind !== 'none' ? ['none'] : [])] as $k)<option value="{{ $k }}" @selected($kind === $k)>{{ __('shf::shf.kind_option.'.$k) }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.select name="template_id" :label="__('shf::shf.ui.template')" :placeholder="__('common.ui.choose')" :hint="__('shf::shf.ui.template_hint')">
                            @foreach ($templates as $t)<option value="{{ $t['id'] }}" @selected($chosen === $t['id'])>{{ $t['code'] }} · {{ $t['name'] }} ({{ DateText::clock($t['version']->start_time) }}–{{ DateText::clock($t['version']->end_time) }})</option>@endforeach
                        </x-ui.select>
                        <x-ui.input name="note" :label="__('shf::shf.ui.note')" :value="old('note', $current?->note)" />
                        <x-ui.button type="submit" icon="check">{{ __('shf::shf.ui.save_draft') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
            <x-ui.card><p class="text-sm text-muted">{{ __('shf::shf.ui.draft_note') }}</p></x-ui.card>
        </div>
    </div>
</x-layouts.management>
