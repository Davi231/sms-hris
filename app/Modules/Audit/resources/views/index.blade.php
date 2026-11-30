@php
    use App\Support\Scope\Access;
    use Illuminate\Support\HtmlString;
    use Illuminate\Support\Facades\Blade;

    $tone = ['success' => 'approved', 'denied' => 'pending', 'failed' => 'rejected'];
    $columns = [
        ['key' => 'occurred_at', 'label' => __('audit::audit.ui.time'), 'render' => fn ($r) => new HtmlString('<a class="font-semibold text-royal underline-offset-2 hover:underline tabular-nums" href="'.e(route('audit.show', $r->id)).'">'.e(\App\Support\Locale\DateText::precise($r->occurred_at)).' UTC</a>')],
        ['key' => 'actor', 'label' => __('audit::audit.ui.actor'), 'render' => fn ($r) => $r->actor_id ? ($actors[$r->actor_id] ?? '#'.$r->actor_id) : null],
        ['key' => 'action', 'label' => __('audit::audit.ui.action'), 'render' => fn ($r) => new HtmlString('<code class="text-xs">'.e($r->action).'</code>'.($r->critical ? ' <span class="inline-flex items-center gap-1 rounded-pill bg-pending-bg px-2 py-0.5 text-xs font-semibold text-pending">'.e(__('audit::audit.ui.critical')).'</span>' : ''))],
        ['key' => 'object', 'label' => __('audit::audit.ui.object'), 'render' => fn ($r) => $r->object_type ? class_basename($r->object_type).' #'.$r->object_id : null],
        ['key' => 'result', 'label' => __('audit::audit.ui.result'), 'render' => fn ($r) => new HtmlString(Blade::render('<x-ui.status-chip :status="$s" :label="$l" />', ['s' => $tone[$r->result] ?? 'new', 'l' => __('audit::audit.result.'.$r->result)]))],
    ];
@endphp

<x-layouts.management :title="__('audit::audit.ui.title')" :description="__('audit::audit.ui.description')"
                      :breadcrumbs="[['label' => __('common.settings.title')], ['label' => __('audit::audit.ui.title')]]">
    <x-nav.settings />

    @if (session('feedback'))
        <x-ui.alert variant="success" class="mb-4" :reference="session('feedback.id')">{{ session('feedback.message') }}</x-ui.alert>
    @endif
    @if ($errors->any())
        <x-ui.alert class="mb-4"><ul class="list-disc pl-5">@foreach ($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-ui.alert>
    @endif

    <x-ui.data-table :caption="__('audit::audit.ui.title')" :columns="$columns" :rows="$rows" :search="$filters['search'] ?? ''" :active-filters="count(array_diff_key($filters, ['search' => 1]))">
        <x-slot:filters>
            <div class="w-40">
                <x-ui.select name="result" :label="__('audit::audit.ui.result')" :placeholder="__('audit::audit.ui.all')">
                    @foreach (['success', 'denied', 'failed'] as $r)<option value="{{ $r }}" @selected(($filters['result'] ?? '') === $r)>{{ __('audit::audit.result.'.$r) }}</option>@endforeach
                </x-ui.select>
            </div>
            <div class="w-40">
                <x-ui.select name="domain" :label="__('audit::audit.ui.domain')" :placeholder="__('audit::audit.ui.all')">
                    @foreach ($domains as $d)<option value="{{ $d }}" @selected(($filters['domain'] ?? '') === $d)>{{ $d }}</option>@endforeach
                </x-ui.select>
            </div>
            <div class="w-40"><x-ui.input name="from" type="date" :label="__('audit::audit.ui.from')" :value="$filters['from'] ?? ''" :error="false" /></div>
            <div class="w-40"><x-ui.input name="to" type="date" :label="__('audit::audit.ui.to')" :value="$filters['to'] ?? ''" :error="false" /></div>
            <div class="w-40">
                <x-ui.select name="critical" :label="__('audit::audit.ui.critical_only')" :placeholder="__('audit::audit.ui.all')">
                    <option value="1" @selected(($filters['critical'] ?? '') === '1')>{{ __('audit::audit.ui.critical') }}</option>
                </x-ui.select>
            </div>
        </x-slot:filters>
    </x-ui.data-table>

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        @access('AUD.export')
            <x-ui.card :title="__('audit::audit.ui.export')">
                <p class="mb-3 text-sm text-muted">{{ __('audit::audit.ui.export_note') }}</p>
                <form method="POST" action="{{ route('audit.export') }}" data-no-busy>
                    @csrf
                    @foreach ($filters as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                    <x-ui.button type="submit" icon="arrow-down-tray">{{ __('audit::audit.ui.export') }}</x-ui.button>
                </form>
            </x-ui.card>
        @endaccess
        @access('AUD.review')
            <x-ui.card :title="__('audit::audit.ui.review')">
                <form method="POST" action="{{ route('audit.review') }}" class="grid gap-3 sm:grid-cols-2">
                    @csrf
                    <x-ui.input name="from" type="date" :label="__('audit::audit.ui.from')" :required="true" />
                    <x-ui.input name="to" type="date" :label="__('audit::audit.ui.to')" :required="true" />
                    <div class="sm:col-span-2"><x-ui.input name="note" :label="__('audit::audit.ui.review_note')" :required="true" /></div>
                    <div class="sm:col-span-2"><x-ui.button type="submit" variant="secondary" icon="check-badge">{{ __('audit::audit.ui.review_record') }}</x-ui.button></div>
                </form>
            </x-ui.card>
        @endaccess
    </div>
</x-layouts.management>
