{{-- Pola Home Employee (contoh): sapaan, cincin kehadiran, Clock In, menu utama, jadwal. Data = contoh. --}}
<x-layouts.employee title="Beranda">
    <x-slot:hero>
        <h1 class="font-display text-xl font-extrabold">Halo, Contoh!</h1>
        <p class="text-sm text-on-navy">Security Services · Site Alfa</p>

        <div class="on-dark mt-4 flex items-center gap-4 rounded-card bg-white/10 p-4 ring-1 ring-white/15">
            <x-ui.attendance-ring :value="94" label="Kehadiran bulan ini" />
            <div class="min-w-0 flex-1">
                <p class="text-sm text-on-navy">Kehadiran bulan ini</p>
                <p class="font-display text-xl font-extrabold tabular-nums">21 hari kerja</p>
                <p class="mt-0.5 text-xs text-on-navy">Shift hari ini · 08.00–17.00</p>
                <x-ui.button variant="accent" :arrow="true" class="mt-3 w-full">Clock In</x-ui.button>
            </div>
        </div>
    </x-slot:hero>

    <section aria-labelledby="menu-utama">
        <div class="mb-3 flex items-center justify-between">
            <h2 id="menu-utama" class="font-display text-lg font-bold">Menu utama</h2>
            <span class="inline-flex min-h-11 items-center text-sm font-semibold text-royal" aria-disabled="true">Lihat semua</span>
        </div>
        <x-nav.quick-access />
    </section>

    <section class="mt-6" aria-labelledby="jadwal">
        <div class="mb-3 flex items-center justify-between">
            <h2 id="jadwal" class="font-display text-lg font-bold">Jadwal kerja</h2>
            <span class="inline-flex min-h-11 items-center text-sm font-semibold text-royal" aria-disabled="true">Lihat semua</span>
        </div>
        <x-ui.card tone="hero">
            <div class="flex items-center gap-3">
                <span class="grid size-12 shrink-0 place-items-center rounded-control bg-white/10"><x-ui.icon name="calendar-days" class="size-6" /></span>
                <div>
                    <p class="text-sm text-on-navy">Shift pagi</p>
                    <p class="font-display text-lg font-bold tabular-nums">08.00–17.00</p>
                    <p class="text-sm text-on-navy">Site Alfa</p>
                </div>
            </div>
        </x-ui.card>
    </section>
</x-layouts.employee>
