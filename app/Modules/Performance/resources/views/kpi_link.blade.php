{{-- Pada halaman KPI karyawan. $published (dari composer) = penilaian terbit yang boleh dibuka, atau null. --}}
@if ($published)
    <x-ui.button :href="route('per.mine.show', $published)" :arrow="true" class="mt-3 w-full justify-center">{{ __('per::per.ui.view_result') }}</x-ui.button>
@else
    <p class="mt-1 text-sm text-muted">{{ __('kpi::kpi.ui.published_later') }}</p>
@endif
