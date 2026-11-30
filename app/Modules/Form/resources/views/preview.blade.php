<x-layouts.management :title="__('frm::frm.ui.preview')" :description="$template->code.' · '.__('frm::frm.ui.version_line', ['version' => $version->version, 'name' => $version->name])"
    :breadcrumbs="[['label' => __('common.nav.management.work_kpi')], ['label' => __('frm::frm.ui.title'), 'href' => route('frm.index')], ['label' => $template->code, 'href' => route('frm.show', $template)], ['label' => __('frm::frm.ui.preview')]]">
    <x-nav.work />
    <p class="mb-3 text-sm text-muted">{{ __('frm::frm.ui.preview_only') }}</p>
    {{-- Lebar ponsel: kontrol dinonaktifkan; tidak ada data yang disimpan. --}}
    <div class="mx-auto w-full max-w-[390px] space-y-3 rounded-card bg-surface p-3 shadow-raised">
        <h2 class="font-display text-lg font-bold break-words">{{ $version->name }}</h2>
        @if ($version->description)<p class="text-sm text-muted break-words">{{ $version->description }}</p>@endif
        @forelse ($version->fields as $field)
            <fieldset data-preview-field class="rounded-card bg-white p-4 shadow-soft">
                <legend class="sr-only">{{ $field->label }}</legend>
                <p class="mb-1.5 text-sm font-medium break-words" aria-hidden="true">{{ $field->label }}@if ($field->required) <span class="text-danger">*</span>@endif</p>
                @switch($field->type->value)
                    @case('choice')
                    @case('checklist')
                        @foreach ($field->options ?? [] as $option)
                            <label class="flex min-h-11 items-center gap-3 text-sm"><input type="{{ $field->type->value === 'choice' ? 'radio' : 'checkbox' }}" disabled class="size-5"><span class="break-words">{{ $option['label'] }}</span></label>
                        @endforeach
                        @break
                    @case('photo')
                        <input type="file" accept="image/*" disabled aria-label="{{ $field->label }}" class="min-h-11 w-full rounded-control border border-field bg-light px-3 py-2 text-sm">
                        <p class="mt-1 text-xs text-muted">{{ __('frm::frm.ui.rule_photos', ['min' => $field->min_photos, 'max' => $field->max_photos]) }}</p>
                        @break
                    @default
                        <input type="{{ $field->type->value }}" disabled aria-label="{{ $field->label }}" class="min-h-11 w-full rounded-control border border-field bg-light px-3 py-2 text-sm">
                        @if ($field->type->value === 'number' && ($field->min_value !== null || $field->max_value !== null))
                            <p class="mt-1 text-xs text-muted">{{ implode(' · ', array_filter([$field->min_value !== null ? __('frm::frm.ui.rule_min', ['min' => $field->min_value]) : null, $field->max_value !== null ? __('frm::frm.ui.rule_max', ['max' => $field->max_value]) : null])) }}</p>
                        @endif
                @endswitch
                @if ($field->help)<p class="mt-1 text-xs text-muted break-words">{{ $field->help }}</p>@endif
            </fieldset>
        @empty
            <x-ui.empty-state icon="document-plus" :title="__('frm::frm.ui.no_fields_title')" :description="__('frm::frm.ui.no_fields_body')" />
        @endforelse
        <x-ui.button type="button" :disabled="true" class="w-full justify-center" icon="paper-airplane">{{ __('frm::frm.ui.submit_preview') }}</x-ui.button>
    </div>
</x-layouts.management>
