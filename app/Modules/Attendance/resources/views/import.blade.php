@php use App\Support\Locale\DateText; use Illuminate\Support\Str; $applicable = $preview && ($preview['valid'] || ($mode === 'valid_only' && $preview['valid_count'] > 0)); @endphp
<x-layouts.management :title="__('att::att.ui.import')" :description="__('att::att.ui.import_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('att::att.ui.import')]]">
    <x-nav.time /><x-nav.attendance />
    @include('att::partials_feedback')
    <div class="space-y-4">
        <x-ui.card :title="__('att::att.ui.import_upload')">
            <p class="text-sm text-muted">{{ __('att::att.ui.import_format') }}</p>
            <pre class="mt-2 overflow-x-auto rounded-control bg-surface p-3 text-xs">employee_number,work_date,clock_in,clock_out
EMP-000001,2026-11-02,07:55,16:05</pre>
            <form method="POST" action="{{ route('att.import.preview') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-end gap-3">@csrf
                <x-ui.input name="file" type="file" accept=".csv" :label="__('att::att.ui.import_file')" :required="true" />
                <x-ui.button type="submit" variant="secondary" icon="eye">{{ __('att::att.ui.preview') }}</x-ui.button>
            </form>
            <p class="mt-2 text-xs text-muted">{{ __('att::att.ui.import_mode.'.$mode) }}</p>
        </x-ui.card>
        @if ($preview)
            <x-ui.card :title="$name">
                <p class="text-sm" aria-live="polite">{{ __('att::att.ui.import_counts', ['valid' => $preview['valid_count'], 'total' => count($preview['rows'])]) }}</p>
                @foreach (collect($preview['rows'])->sortBy(fn ($r) => $r['errors'] === [] ? 1 : 0)->take(200) as $row)
                    <div class="flex flex-wrap items-center gap-2 border-b border-line py-2 text-sm last:border-0">
                        <span class="text-xs text-muted tabular-nums">{{ __('att::att.ui.line', ['number' => $row['line']]) }}</span><code class="text-xs">{{ $row['number'] }}</code>
                        <span class="font-semibold break-words">{{ $row['name'] }}</span><span class="tabular-nums">{{ DateText::value($row['date']) }} {{ $row['in'] }}–{{ $row['out'] }}</span>
                        @forelse ($row['errors'] as $error)<span class="text-xs text-danger">{{ $error }}</span>@empty<span class="text-xs font-semibold text-approved">{{ __('att::att.ui.ready') }}</span>@endforelse
                    </div>
                @endforeach
                @if ($applicable)
                    <form method="POST" action="{{ route('att.import.apply') }}" class="mt-3">@csrf
                        <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="token" value="{{ $token }}">
                        <x-ui.button type="submit" icon="check">{{ __('att::att.ui.import_apply', ['count' => $preview['valid_count']]) }}</x-ui.button>
                    </form>
                @else
                    <x-ui.alert class="mt-3">{{ __('att::att.errors.import_invalid') }}</x-ui.alert>
                @endif
            </x-ui.card>
        @endif
    </div>
</x-layouts.management>
