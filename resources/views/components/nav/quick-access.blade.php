{{-- "Menu Utama" Employee: 8 ubin (4 kolom) untuk menu di luar menu bawah, urutan PRD J. Ubin pertama disorot; baris kedua bernuansa light. --}}
@php
    $bottom = collect(config('navigation.employee_bottom'))->pluck('key');
    $items = collect(config('navigation.employee'))->reject(fn ($item) => $bottom->contains($item['key']))->values();
@endphp

<nav aria-label="{{ __('common.nav.quick_access') }}">
    <ul class="grid grid-cols-4 gap-x-2 gap-y-4">
        @foreach ($items as $index => $item)
            <li class="flex justify-center">
                <x-ui.feature-tile :label="__('common.nav.employee.'.$item['key'])" :icon="$item['icon']" :href="empty($item['route']) ? null : route($item['route'])"
                    :active="$index === 0" :tone="$index < 4 ? 'white' : 'light'" data-tile="{{ $item['key'] }}" />
            </li>
        @endforeach
    </ul>
</nav>
