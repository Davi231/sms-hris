@php use App\Modules\Config\ParameterFormatter as F; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('cfg::cfg.ui.import')" :description="__('cfg::cfg.ui.import_description')"
                      :breadcrumbs="[['label' => __('common.settings.title')], ['label' => __('cfg::cfg.ui.title'), 'href' => route('cfg.index')], ['label' => __('cfg::cfg.ui.import')]]">
    <x-nav.settings />
    @include('cfg::partials.feedback')

    <x-ui.card :title="__('cfg::cfg.ui.upload')" class="mb-4">
        <form method="POST" action="{{ route('cfg.import.preview') }}" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <label class="block text-sm font-medium">{{ __('cfg::cfg.ui.file') }}
                <input type="file" name="file" accept=".json,.csv" required class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white p-2 text-sm file:mr-3 file:min-h-8 file:rounded-control file:border-0 file:bg-light file:px-3 file:font-semibold file:text-royal">
            </label>
            <p class="text-sm text-muted">{{ __('cfg::cfg.ui.file_hint') }}</p>
            <x-ui.button type="submit" icon="eye">{{ __('cfg::cfg.ui.preview') }}</x-ui.button>
        </form>
    </x-ui.card>

    @if ($preview)
        <x-ui.card :title="__('cfg::cfg.ui.preview_of', ['name' => $preview['name']])">
            @if ($preview['valid'])
                <x-ui.alert variant="success" class="mb-3">{{ __('cfg::cfg.ui.preview_valid', ['count' => count($preview['rows'])]) }}</x-ui.alert>
            @else
                <x-ui.alert class="mb-3">{{ __('cfg::cfg.ui.preview_invalid') }}</x-ui.alert>
            @endif
            <div class="space-y-3">
                @foreach ($preview['rows'] as $r)
                    <div class="rounded-control bg-surface p-3 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="tabular-nums text-muted">#{{ $r['line'] }}</span><code class="text-xs">{{ $r['key'] }}</code>
                            <x-ui.status-chip :status="$r['errors'] ? 'rejected' : 'approved'" :label="$r['errors'] ? __('cfg::cfg.ui.row_error') : __('cfg::cfg.ui.row_ok')" />
                        </div>
                        @if ($r['value'] !== null || ! $r['errors'])
                            <p class="mt-1 tabular-nums break-words">{{ is_array($r['current']) ? implode(', ', $r['current']) : (is_bool($r['current']) ? ($r['current'] ? __('cfg::cfg.ui.yes') : __('cfg::cfg.ui.no')) : $r['current']) }} → <strong>{{ is_array($r['value']) ? implode(', ', $r['value']) : (is_bool($r['value']) ? ($r['value'] ? __('cfg::cfg.ui.yes') : __('cfg::cfg.ui.no')) : $r['value']) }}</strong>
                                <span class="text-muted">· {{ \App\Support\Locale\DateText::value($r['effective_from']) }}</span></p>
                        @endif
                        @foreach ($r['errors'] as $e)<p class="mt-1 text-danger">{{ $e }}</p>@endforeach
                    </div>
                @endforeach
            </div>
            @if ($preview['valid'])
                <form method="POST" action="{{ route('cfg.import.apply') }}" class="mt-4">@csrf
                    <input type="hidden" name="token" value="{{ $token }}"><input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.button type="submit" icon="check">{{ __('cfg::cfg.ui.apply_as_drafts') }}</x-ui.button>
                </form>
            @endif
        </x-ui.card>
    @endif
</x-layouts.management>
