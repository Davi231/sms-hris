@props([
    'label',
    'id',
    'hint' => null,
    'error' => null,
    'required' => false,
    'inline' => false, // checkbox, radio, toggle: kontrol di kiri, label di kanan
])

{{-- Pembungkus label + petunjuk + pesan error untuk semua kontrol formulir. --}}
<div {{ $attributes }}>
    @if ($inline)
        {{-- Seluruh baris adalah label: area klik/sentuh >= 44 px, bukan hanya kotak 20 px. --}}
        <label for="{{ $id }}" class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium has-[:disabled]:cursor-not-allowed">
            {{ $slot }}
            <span>{{ $label }}@if ($required) <span class="text-danger" aria-hidden="true">*</span><span class="sr-only"> {{ __('common.ui.required') }}</span>@endif</span>
        </label>
    @else
        <label for="{{ $id }}" class="mb-1.5 block text-sm font-medium">
            {{ $label }}@if ($required) <span class="text-danger" aria-hidden="true">*</span><span class="sr-only"> {{ __('common.ui.required') }}</span>@endif
        </label>
        {{ $slot }}
    @endif

    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1.5 text-sm text-muted">{{ $hint }}</p>
    @endif
    <div aria-live="polite">
        @if ($error)
            <p id="{{ $id }}-error" class="mt-1.5 flex items-start gap-1.5 text-sm font-medium text-danger">
                <x-ui.icon name="exclamation-circle" class="mt-0.5 size-4" />
                <span>{{ $error }}</span>
            </p>
        @endif
    </div>
</div>
