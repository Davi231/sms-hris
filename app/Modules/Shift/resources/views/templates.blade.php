@php
    use App\Support\Concurrency\RecordVersion;
    use App\Support\Locale\DateText;
    use App\Support\Time\BusinessDate;
    use Illuminate\Support\Str;
@endphp
<x-layouts.management :title="__('shf::shf.ui.templates')" :description="__('shf::shf.ui.templates_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('shf::shf.ui.templates')]]">
    <x-nav.time />
    @include('shf::partials_feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            @forelse ($rows as $t)
                @php $now = $t->versions->first(fn ($v) => $v->effective_from->toDateString() <= BusinessDate::today()) ?? $t->versions->last(); @endphp
                <x-ui.card>
                    <div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $t->name }}</h2><code class="text-xs">{{ $t->code }}</code>@include('shf::state', ['state' => $t->status])</div>
                    <p class="mt-1 text-sm text-muted">{{ $t->site?->name ?? __('shf::shf.ui.all_sites') }}</p>
                    @foreach ($t->versions as $v)
                        <p class="text-sm tabular-nums">{{ DateText::clock($v->start_time) }}–{{ DateText::clock($v->end_time) }}@if ($v->crossesMidnight()) <span class="text-xs font-semibold text-royal">{{ __('shf::shf.ui.next_day') }}</span>@endif
                            · {{ __('shf::shf.ui.break_value', ['minutes' => $v->break_minutes]) }}@if ($v->break_start) ({{ DateText::clock($v->break_start) }})@endif
                            · <span class="text-muted">{{ __('shf::shf.ui.since', ['date' => DateText::date($v->effective_from)]) }}</span></p>
                    @endforeach
                    @if ($editable[$t->id] && $t->status === 'active')
                        <details class="mt-3">
                            <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-semibold text-royal">{{ __('shf::shf.ui.edit') }}</summary>
                            <form method="POST" action="{{ route('shf.templates.update', $t) }}" class="mt-2 grid gap-3 sm:grid-cols-2">@csrf
                                <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ RecordVersion::of($t, $t->versions) }}">
                                <x-ui.input name="name" id="name-{{ $t->id }}" :label="__('shf::shf.ui.name')" :value="$t->name" :required="true" />
                                <x-ui.input name="effective_from" id="effective-{{ $t->id }}" type="date" :label="__('shf::shf.ui.effective_from')" :value="BusinessDate::today()" :min="BusinessDate::today()" />
                                <x-ui.input name="start_time" id="start-{{ $t->id }}" type="time" :label="__('shf::shf.ui.start_time')" :value="$now->start_time" />
                                <x-ui.input name="end_time" id="end-{{ $t->id }}" type="time" :label="__('shf::shf.ui.end_time')" :value="$now->end_time" />
                                <x-ui.input name="break_start" id="bstart-{{ $t->id }}" type="time" :label="__('shf::shf.ui.break_start')" :value="$now->break_start" />
                                <x-ui.input name="break_minutes" id="bmin-{{ $t->id }}" type="number" min="0" :label="__('shf::shf.ui.break_minutes')" :value="$now->break_minutes" />
                                <div class="sm:col-span-2"><x-ui.input name="reason" id="reason-{{ $t->id }}" :label="__('common.ui.reason')" :hint="__('shf::shf.ui.reason_times_hint')" /></div>
                                <div><x-ui.button type="submit" size="sm" icon="check">{{ __('shf::shf.ui.save') }}</x-ui.button></div>
                            </form>
                        </details>
                        <x-ui.modal-confirm id="template-off-{{ $t->id }}" class="mt-2" :name="$t->code.' · '.$t->name" :title="__('shf::shf.ui.deactivate_title')" :impact="__('shf::shf.ui.deactivate_template_impact')" :confirm-label="__('shf::shf.ui.deactivate')"
                            :action="route('shf.templates.deactivate', $t)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                            <x-slot:trigger><x-ui.button type="button" variant="secondary" size="sm" icon="no-symbol">{{ __('shf::shf.ui.deactivate') }}</x-ui.button></x-slot:trigger>
                        </x-ui.modal-confirm>
                    @endif
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty-state icon="clock" :title="__('shf::shf.ui.templates_empty_title')" :description="__('shf::shf.ui.templates_empty_body')" /></x-ui.card>
            @endforelse
        </div>
        <div class="space-y-4 xl:self-start">
            @if ($canConfigure)
                <x-ui.card :title="__('shf::shf.ui.add_template')">
                    <form method="POST" action="{{ route('shf.templates.store') }}" class="space-y-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}">
                        <x-ui.input name="code" :label="__('shf::shf.ui.code')" :value="old('code')" :required="true" :hint="__('shf::shf.ui.code_hint')" />
                        <x-ui.input name="name" :label="__('shf::shf.ui.name')" :value="old('name')" :required="true" />
                        <x-ui.select name="site_id" :label="__('shf::shf.ui.site')" :required="! $companyWide" :placeholder="$companyWide ? __('shf::shf.ui.all_sites') : __('common.ui.choose')">
                            @foreach ($sites as $id => $name)<option value="{{ $id }}" @selected((int) old('site_id') === (int) $id)>{{ $name }}</option>@endforeach
                        </x-ui.select>
                        <x-ui.input name="start_time" type="time" :label="__('shf::shf.ui.start_time')" :value="old('start_time')" :required="true" />
                        <x-ui.input name="end_time" type="time" :label="__('shf::shf.ui.end_time')" :value="old('end_time')" :required="true" :hint="__('shf::shf.ui.end_hint')" />
                        <x-ui.input name="break_start" type="time" :label="__('shf::shf.ui.break_start')" :value="old('break_start')" />
                        <x-ui.input name="break_minutes" type="number" min="0" :label="__('shf::shf.ui.break_minutes')" :value="old('break_minutes', 0)" />
                        <x-ui.input name="effective_from" type="date" :label="__('shf::shf.ui.effective_from')" :value="old('effective_from', BusinessDate::today())" />
                        <x-ui.button type="submit" icon="plus">{{ __('shf::shf.ui.save') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
            <x-ui.card><p class="text-sm text-muted">{{ __('shf::shf.ui.templates_note') }}</p></x-ui.card>
        </div>
    </div>
</x-layouts.management>
