{{-- Halaman galat generik (PRD J.1): tidak membocorkan alasan penolakan atau keberadaan objek. --}}
<x-layouts.guest :title="__('common.errors.403.title')">
    <x-ui.empty-state as="h1" icon="{{ $icon ?? 'shield-exclamation' }}" :title="__('common.errors.403.title')" :description="__('common.errors.403.body')">
        <x-ui.button :href="url('/')" variant="secondary">{{ __('common.errors.home') }}</x-ui.button>
    </x-ui.empty-state>
</x-layouts.guest>
