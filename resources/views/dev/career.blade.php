{{-- Pola beranda Career (contoh): navbar + hero + daftar lowongan. Data = contoh. --}}
<x-layouts.career title="Lowongan" :hero="true" hero-title="Bergabung bersama tim profesional SMS HRIS"
                  hero-text="Bangun karier di lingkungan kerja yang profesional, aman, dan berkembang.">
    <h2 class="mb-4 font-display text-xl font-bold">Lowongan terbaru</h2>
    <ul class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        @foreach ([['Security Guard', 'Security', 'Jakarta'], ['Cleaning Service', 'Facility', 'Bandung'], ['Receptionist', 'Support', 'Surabaya']] as [$job, $group, $city])
            <li>
                <x-ui.card :href="'#'.Str::slug($job)">
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="font-display text-base font-bold">{{ $job }}</h3>
                        <x-ui.status-chip status="new" />
                    </div>
                    <p class="mt-1 text-sm text-muted">{{ $group }} · {{ $city }}</p>
                    <p class="mt-3 inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-royal">Lihat detail <x-ui.icon name="arrow-right" class="size-4" /></p>
                </x-ui.card>
            </li>
        @endforeach
    </ul>
</x-layouts.career>
