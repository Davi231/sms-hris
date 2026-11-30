<x-layouts.management :title="__('audit::audit.ui.entry')" :description="$row->action"
                      :breadcrumbs="[['label' => __('common.settings.title')], ['label' => __('audit::audit.ui.title'), 'href' => route('audit.index')], ['label' => '#'.$row->id]]">
    <x-ui.card class="max-w-3xl">
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-muted">{{ __('audit::audit.ui.time') }}</dt><dd class="font-semibold tabular-nums">{{ \App\Support\Locale\DateText::precise($row->occurred_at) }} UTC</dd></div>
            <div><dt class="text-muted">{{ __('audit::audit.ui.actor') }}</dt><dd class="font-semibold">{{ $actor?->name ?? ($row->actor_id ? '#'.$row->actor_id : '—') }}</dd></div>
            <div><dt class="text-muted">{{ __('audit::audit.ui.action') }}</dt><dd><code>{{ $row->action }}</code></dd></div>
            <div><dt class="text-muted">{{ __('audit::audit.ui.result') }}</dt><dd class="font-semibold">{{ __('audit::audit.result.'.$row->result) }}@if ($row->critical) · {{ __('audit::audit.ui.critical') }}@endif</dd></div>
            <div><dt class="text-muted">{{ __('audit::audit.ui.object') }}</dt><dd class="font-semibold">{{ $row->object_type ? class_basename($row->object_type).' #'.$row->object_id : '—' }}@if ($row->object_version) (v{{ $row->object_version }})@endif</dd></div>
            <div><dt class="text-muted">IP</dt><dd class="font-semibold tabular-nums">{{ $row->ip ?? '—' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-muted">{{ __('audit::audit.ui.scope') }}</dt><dd class="font-semibold">{{ $row->scope ? implode(', ', $row->scope) : '—' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-muted">{{ __('audit::audit.ui.correlation') }}</dt><dd class="font-mono text-xs">{{ $row->correlation_id ?? '—' }}</dd></div>
        </dl>

        <h2 class="mb-2 mt-6 font-display text-base font-bold">{{ __('audit::audit.ui.metadata') }}</h2>
        <pre class="overflow-x-auto rounded-control bg-surface p-3 text-xs" tabindex="0">{{ json_encode(\App\Support\Audit\Redactor::redact($row->metadata ?? []), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>

        <x-ui.button :href="route('audit.index')" variant="secondary" icon="arrow-left" class="mt-6">{{ __('audit::audit.ui.back') }}</x-ui.button>
    </x-ui.card>
</x-layouts.management>
