@php
    use App\Support\Locale\DateText;
    use Illuminate\Support\Str;
    $weekdays = array_map('intval', (array) $input['weekdays']);
    $writable = $plan ? $plan['counts']['create'] + $plan['counts']['replace'] + $plan['counts']['discard'] : 0;
    $selects = ['site_id' => ['site', $siteFilter], 'project_id' => ['project', $projectFilter], 'position_id' => ['position', $positionFilter], 'unit_id' => ['unit', $unitFilter]];
@endphp
<x-layouts.management :title="__('shf::shf.ui.bulk')" :description="__('shf::shf.ui.bulk_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('shf::shf.ui.title'), 'href' => route('shf.index')], ['label' => __('shf::shf.ui.bulk')]]">
    <x-nav.time />
    @include('shf::partials_feedback')
    @if ($problem)<x-ui.alert class="mb-4">{{ $problem }}</x-ui.alert>@endif

    <form method="GET" action="{{ route('shf.bulk') }}" class="mb-4 space-y-4 rounded-card bg-white p-4 shadow-soft">
        <input type="hidden" name="preview" value="1">
        <fieldset class="flex flex-wrap items-end gap-3"><legend class="mb-2 font-display text-base font-bold">{{ __('shf::shf.ui.group') }}</legend>
            @foreach ($selects as $name => [$label, $options])
                <div class="w-52"><x-ui.select :name="$name" :label="__('shf::shf.ui.'.$label)" :placeholder="__('common.ui.all')">@foreach ($options as $id => $text)<option value="{{ $id }}" @selected((int) ($input[$name] ?? 0) === (int) $id)>{{ $text }}</option>@endforeach</x-ui.select></div>
            @endforeach
            <div class="min-w-64 flex-1"><x-ui.input name="employee_numbers" :label="__('shf::shf.ui.employee_numbers')" :value="$input['employee_numbers'] ?? ''" :hint="__('shf::shf.ui.employee_numbers_hint')" /></div>
        </fieldset>
        <fieldset class="flex flex-wrap items-end gap-3"><legend class="mb-2 font-display text-base font-bold">{{ __('shf::shf.ui.schedule') }}</legend>
            <div class="w-44"><x-ui.input name="from" type="date" :label="__('shf::shf.ui.from')" :value="$input['from']" :required="true" /></div>
            <div class="w-44"><x-ui.input name="to" type="date" :label="__('shf::shf.ui.to')" :value="$input['to']" :required="true" /></div>
            <div class="w-52"><x-ui.select name="mode" :label="__('shf::shf.ui.kind')">@foreach (['shift', 'pattern', 'off', 'none'] as $m)<option value="{{ $m }}" @selected($input['mode'] === $m)>{{ __('shf::shf.mode.'.$m) }}</option>@endforeach</x-ui.select></div>
            <div class="w-60"><x-ui.select name="template_id" :label="__('shf::shf.ui.template')" :placeholder="__('common.ui.choose')">@foreach ($templates as $t)<option value="{{ $t->id }}" @selected((int) ($input['template_id'] ?? 0) === $t->id)>{{ $t->code }} · {{ $t->name }}</option>@endforeach</x-ui.select></div>
            <div class="w-60"><x-ui.select name="pattern_id" :label="__('shf::shf.ui.pattern')" :placeholder="__('common.ui.choose')">@foreach ($patterns as $p)<option value="{{ $p->id }}" @selected((int) ($input['pattern_id'] ?? 0) === $p->id)>{{ $p->code }} · {{ $p->name }}</option>@endforeach</x-ui.select></div>
            <div class="w-40"><x-ui.input name="offset" type="number" min="0" :label="__('shf::shf.ui.offset')" :value="$input['offset'] ?? 0" :hint="__('shf::shf.ui.offset_hint')" /></div>
        </fieldset>
        <fieldset class="flex flex-wrap gap-4"><legend class="mb-1 text-sm font-semibold">{{ __('shf::shf.ui.weekdays') }}</legend>
            @foreach (range(1, 7) as $n)<x-ui.checkbox name="weekdays[]" id="weekday-{{ $n }}" :value="$n" :label="__('shf::shf.weekday.'.$n)" :checked="in_array($n, $weekdays, true)" />@endforeach
        </fieldset>
        <div class="flex flex-wrap items-center gap-6">
            <input type="hidden" name="holidays" value="0">
            <x-ui.checkbox name="holidays" :label="__('shf::shf.ui.use_holidays')" :checked="(bool) $input['holidays']" />
            <x-ui.checkbox name="overwrite" :label="__('shf::shf.ui.overwrite')" :checked="(bool) ($input['overwrite'] ?? false)" />
            <x-ui.button type="submit" variant="secondary" icon="eye">{{ __('shf::shf.ui.preview') }}</x-ui.button>
        </div>
    </form>

    @if ($plan)
        <x-ui.card :title="__('shf::shf.ui.preview')">
            <p class="text-sm" aria-live="polite">{{ __('shf::shf.ui.bulk_counts', $plan['counts']) }}</p>
            @forelse (collect($plan['rows'])->sortBy(fn ($r) => $r['action'] === 'blocked' ? 0 : 1)->take(200) as $row)
                <div class="flex flex-wrap items-center gap-2 border-b border-line py-2 text-sm last:border-0">
                    <span class="min-w-40 font-semibold break-words">{{ $row['employee']->full_name }}</span><span class="tabular-nums">{{ DateText::weekday($row['date']) }}</span>
                    <span class="font-semibold {{ $row['action'] === 'blocked' ? 'text-danger' : 'text-royal' }}">{{ __('shf::shf.action.'.$row['action']) }}</span>
                    @if ($row['candidate'])@include('shf::summary', ['entry' => $row['candidate']])@endif
                    @if ($row['reason'])<span class="text-xs text-muted">{{ __('shf::shf.skip.'.$row['reason']) }}</span>@endif
                    @foreach ($row['errors'] as $error)<span class="text-xs text-danger">{{ $error }}</span>@endforeach
                </div>
            @empty
                <x-ui.empty-state icon="user-group" :title="__('common.ui.empty_no_results_title')" :description="__('shf::shf.ui.bulk_empty')" />
            @endforelse
            @if (count($plan['rows']) > 200)<p class="mt-2 text-xs text-muted">{{ __('shf::shf.ui.bulk_more', ['count' => count($plan['rows']) - 200]) }}</p>@endif
            @if ($writable > 0)
                <form method="POST" action="{{ route('shf.bulk.apply') }}" class="mt-3">@csrf
                    <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $plan['version'] }}">
                    @foreach ($spec as $name => $value)
                        @foreach ((array) $value as $item)<input type="hidden" name="{{ is_array($value) ? $name.'[]' : $name }}" value="{{ $item }}">@endforeach
                    @endforeach
                    <x-ui.button type="submit" icon="check">{{ __('shf::shf.ui.bulk_apply', ['count' => $writable]) }}</x-ui.button>
                </form>
            @endif
        </x-ui.card>
    @endif
</x-layouts.management>
