@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('emp::emp.ui.import')" :description="__('emp::emp.ui.import_description')"
                      :breadcrumbs="[['label' => __('common.nav.management.people_organization')], ['label' => __('emp::emp.ui.title'), 'href' => route('emp.index')], ['label' => __('emp::emp.ui.import')]]">
    <x-nav.people />
    @include('emp::partials_feedback')

    <x-ui.card :title="__('emp::emp.ui.upload')" class="mb-4">
        <form method="POST" action="{{ route('emp.import.preview') }}" enctype="multipart/form-data" class="space-y-3">@csrf
            <label class="block text-sm font-medium">{{ __('emp::emp.ui.file') }}
                <input type="file" name="file" accept=".json,.csv" required class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white p-2 text-sm file:mr-3 file:min-h-8 file:rounded-control file:border-0 file:bg-light file:px-3 file:font-semibold file:text-royal">
            </label>
            <p class="text-sm text-muted">{{ __('emp::emp.ui.file_hint', ['columns' => implode(', ', \App\Modules\Employee\EmployeeImport::REQUIRED)]) }}</p>
            <p class="text-sm text-muted">{{ __('emp::emp.ui.mode_'.$mode) }}</p>
            <x-ui.button type="submit" icon="eye">{{ __('emp::emp.ui.preview') }}</x-ui.button>
        </form>
    </x-ui.card>

    @if ($preview)
        <x-ui.card :title="__('emp::emp.ui.preview_of', ['name' => $name])">
            @if ($preview['valid'])
                <x-ui.alert variant="success" class="mb-3">{{ __('emp::emp.ui.preview_valid', ['count' => count($preview['rows'])]) }}</x-ui.alert>
            @else
                <x-ui.alert class="mb-3">{{ __('emp::emp.ui.preview_invalid', ['valid' => $preview['valid_count'], 'total' => count($preview['rows'])]) }}</x-ui.alert>
            @endif
            <div class="space-y-3">
                @foreach ($preview['rows'] as $r)
                    <div class="rounded-control bg-surface p-3 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="tabular-nums text-muted">#{{ $r['line'] }}</span><strong class="break-words">{{ $r['name'] ?: '–' }}</strong>
                            <span class="tabular-nums text-xs text-muted">{{ $r['nik_masked'] }}</span>
                            <x-ui.status-chip :status="$r['errors'] ? 'rejected' : 'approved'" :label="$r['errors'] ? __('emp::emp.ui.row_error') : __('emp::emp.ui.row_ok')" />
                        </div>
                        @foreach ($r['errors'] as $e)<p class="mt-1 text-danger">{{ $e }}</p>@endforeach
                    </div>
                @endforeach
            </div>
            @if ($preview['valid_count'] > 0 && ($preview['valid'] || $mode === 'valid_only'))
                <form method="POST" action="{{ route('emp.import.apply') }}" class="mt-4">@csrf
                    <input type="hidden" name="token" value="{{ $token }}"><input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.button type="submit" icon="check">{{ __('emp::emp.ui.apply_as_drafts') }}</x-ui.button>
                </form>
            @endif
        </x-ui.card>
    @endif
</x-layouts.management>
