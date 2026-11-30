{{-- Pola dashboard Management (contoh): kartu statistik, grafik, aktivitas. Data = contoh. --}}
<x-layouts.management title="Dashboard" description="Contoh susunan dashboard: statistik, grafik, lalu aktivitas dan notifikasi."
                      :breadcrumbs="[['label' => 'Dev', 'href' => route('dev.design-system.index')], ['label' => 'Dashboard']]"
                      user-name="Admin Contoh" user-role="Super Admin (contoh)">
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card label="Total karyawan" value="1.234" icon="users" trend="5,2%" direction="up" />
        <x-ui.stat-card label="Hadir hari ini" value="1.180" icon="calendar-days" trend="94,4%" direction="up" />
        <x-ui.stat-card label="Proyek aktif" value="48" icon="briefcase" />
        <x-ui.stat-card label="Menunggu persetujuan" value="24" icon="clock" trend="3" direction="down" />
    </div>

    <div class="mt-4 grid gap-4 xl:grid-cols-5">
        <x-ui.card title="Distribusi tenaga kerja" class="xl:col-span-2">
            <x-ui.chart-donut title="Distribusi tenaga kerja per kelompok layanan" :segments="$donut" center-label="Karyawan" />
        </x-ui.card>
        <x-ui.card title="Tren kehadiran (7 hari terakhir)" class="xl:col-span-3">
            <x-ui.chart-line title="Tren kehadiran 7 hari" :labels="$lineLabels" :values="$lineValues" series-label="Kehadiran" :min="80" :max="100" />
        </x-ui.card>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <x-ui.card title="Aktivitas terbaru">
            <ul class="divide-y divide-line">
                @foreach ([['Pengajuan cuti Contoh Satu', 'pending'], ['Laporan kerja Site Alfa', 'approved'], ['Kandidat baru posisi Security', 'new'], ['Pengajuan lembur Contoh Dua', 'rejected']] as [$text, $status])
                    <li class="flex items-center justify-between gap-3 py-3 text-sm">
                        <span class="min-w-0 flex-1">{{ $text }}</span>
                        <x-ui.status-chip :status="$status" />
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
        <x-ui.card title="Notifikasi penting">
            <ul class="space-y-2 text-sm">
                @foreach (['12 kontrak akan berakhir dalam 30 hari', '3 pengajuan shift perlu ditinjau', '5 tiket helpdesk menunggu respons'] as $text)
                    <li class="flex items-center gap-3 rounded-control bg-surface p-3">
                        <x-ui.icon name="bell" class="size-5 text-royal" />
                        <span>{{ $text }}</span>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    </div>
</x-layouts.management>
