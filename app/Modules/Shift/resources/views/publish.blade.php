@php
    use App\Support\Locale\DateText;
    use Illuminate\Support\Str;
    $range = DateText::date($filter['from']).' – '.DateText::date($filter['to']);
@endphp
<x-layouts.management :title="__('shf::shf.ui.publish_title')" :description="__('shf::shf.ui.publish_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('shf::shf.ui.publish_title')]]">
    <x-nav.time />
    @include('shf::partials_feedback')
    @if ($problem)<x-ui.alert class="mb-4">{{ $problem }}</x-ui.alert>@endif

    <form method="GET" action="{{ route('shf.publish') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="w-44"><x-ui.input name="from" type="date" :label="__('shf::shf.ui.from')" :value="$filter['from']" /></div>
        <div class="w-44"><x-ui.input name="to" type="date" :label="__('shf::shf.ui.to')" :value="$filter['to']" /></div>
        <div class="w-52">
            <x-ui.select name="site_id" :label="__('shf::shf.ui.site')" :placeholder="__('common.ui.all')">
                @foreach ($siteFilter as $id => $name)<option value="{{ $id }}" @selected($filter['site_id'] === (int) $id)>{{ $name }}</option>@endforeach
            </x-ui.select>
        </div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('shf::shf.ui.show') }}</x-ui.button>
    </form>

    <div class="space-y-4">
        <x-ui.card :title="__('shf::shf.ui.ready_title', ['count' => $ready->count()])">
            @forelse ($ready as $row)
                <div class="flex flex-wrap items-center gap-2 border-b border-line py-2 text-sm last:border-0">
                    <span class="min-w-40 font-semibold break-words">{{ $row->employee->full_name }}</span><span class="tabular-nums">{{ DateText::weekday($row->work_date) }}</span>
                    @include('shf::summary', ['entry' => $row])<span class="text-xs text-muted">{{ $row->site->name }} · {{ $row->site->timezoneLabel() }}</span>
                </div>
            @empty
                <x-ui.empty-state icon="paper-airplane" :title="__('shf::shf.ui.ready_empty_title')" :description="__('shf::shf.ui.ready_empty_body')" />
            @endforelse
            @if ($canPublish && $ready->isNotEmpty())
                <x-ui.modal-confirm id="shf-publish" class="mt-3" :name="$range" :title="__('shf::shf.ui.publish_confirm_title')" :impact="__('shf::shf.ui.publish_impact', ['count' => $ready->count()])" :confirm-label="__('shf::shf.ui.publish')"
                    :action="route('shf.publish.apply')" variant="primary" :reason="false" :fields="['key' => (string) Str::uuid(), 'version' => $version, 'from' => $filter['from'], 'to' => $filter['to'], 'site_id' => $filter['site_id'] ?: '']">
                    <x-slot:trigger><x-ui.button type="button" icon="paper-airplane">{{ __('shf::shf.ui.publish') }}</x-ui.button></x-slot:trigger>
                </x-ui.modal-confirm>
            @endif
        </x-ui.card>

        @if ($blocked !== [])
            <x-ui.card :title="__('shf::shf.ui.blocked_title', ['count' => count($blocked)])">
                @foreach ($blocked as $item)
                    <div class="border-b border-line py-2 text-sm last:border-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <a class="min-w-40 font-semibold text-royal underline" href="{{ route('shf.entry', ['employee' => $item['entry']->employee_id, 'date' => $item['entry']->work_date->toDateString()]) }}">{{ $item['entry']->employee->full_name }}</a>
                            <span class="tabular-nums">{{ DateText::weekday($item['entry']->work_date) }}</span>@include('shf::summary', ['entry' => $item['entry']])
                        </div>
                        <ul class="mt-1 list-disc pl-5 text-danger">@foreach ($item['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endforeach
            </x-ui.card>
        @endif

        @if ($past->isNotEmpty())
            <x-ui.card :title="__('shf::shf.ui.past_title', ['count' => $past->count()])">
                <p class="mb-2 text-sm text-muted">{{ __('shf::shf.ui.past_note') }}</p>
                @foreach ($past as $row)
                    <div class="flex flex-wrap items-center gap-2 border-b border-line py-2 text-sm last:border-0">
                        <span class="min-w-40 font-semibold break-words">{{ $row->employee->full_name }}</span><span class="tabular-nums">{{ DateText::weekday($row->work_date) }}</span>@include('shf::summary', ['entry' => $row])
                    </div>
                @endforeach
                @if ($canSubmit)
                    <form method="POST" action="{{ route('shf.corrections.submit') }}" class="mt-3 flex flex-wrap items-end gap-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $correctionVersion }}">
                        <input type="hidden" name="from" value="{{ $filter['from'] }}"><input type="hidden" name="to" value="{{ $filter['to'] }}"><input type="hidden" name="site_id" value="{{ $filter['site_id'] ?: '' }}">
                        <div class="min-w-64 flex-1"><x-ui.input name="reason" :label="__('common.ui.reason')" :value="old('reason')" :required="true" /></div>
                        <x-ui.button type="submit" icon="paper-airplane">{{ __('shf::shf.ui.submit_correction') }}</x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        @endif

        <x-ui.card :title="__('shf::shf.ui.corrections')">
            @forelse ($corrections as $c)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-2 text-sm last:border-0">
                    <span class="break-words"><span class="font-semibold">{{ $c->number() }}</span> · {{ $c->site->name }} · {{ DateText::date($c->from_date) }} – {{ DateText::date($c->to_date) }}</span>
                    <span class="flex items-center gap-2">@include('shf::state', ['state' => $c->getAttribute('status')])<x-ui.button :href="route('shf.corrections.show', $c)" variant="secondary" size="sm" icon="arrow-right">{{ __('shf::shf.ui.open') }}</x-ui.button></span>
                </div>
            @empty
                <p class="text-sm text-muted">{{ __('shf::shf.ui.corrections_empty') }}</p>
            @endforelse
        </x-ui.card>
    </div>
</x-layouts.management>
