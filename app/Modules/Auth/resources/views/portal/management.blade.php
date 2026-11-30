{{-- Kerangka halaman tujuan portal (TODO: diganti modul DASH/ESS/CAR). --}}
<x-layouts.management :title="__('auth::auth.portal.management.title')">
    <x-ui.card>
        <x-ui.empty-state icon="squares-2x2" :title="__('auth::auth.portal.management.empty_title')" :description="__('auth::auth.portal.management.empty_body')" />
    </x-ui.card>
</x-layouts.management>
