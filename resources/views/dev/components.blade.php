{{-- Pratinjau design system (hanya local). Teks di sini label pengembang, bukan UI produk; semua data adalah contoh. --}}
<x-layouts.management title="Design system" description="Pratinjau komponen. Semua angka dan nama adalah data contoh, bukan data nyata."
                      :breadcrumbs="[['label' => 'Dev'], ['label' => 'Design system']]" user-name="Admin Contoh" user-role="Super Admin (contoh)">

    @php
        // [nama, kelas latar, catatan pemakaian]
        $swatches = [
            ['navy', 'bg-navy', 'sidebar, header, teks utama'], ['royal', 'bg-royal', 'tombol primer, tautan'], ['bright', 'bg-bright', 'fokus, toggle, grafik (bukan teks)'],
            ['soft', 'bg-soft', 'grafik, dekorasi'], ['light', 'bg-light', 'latar sekunder, chip'], ['surface', 'bg-surface', 'latar halaman'],
            ['accent', 'bg-accent', 'aksi utama (teks navy)'], ['accent-soft', 'bg-accent-soft', 'dekorasi'], ['accent-strong', 'bg-accent-strong', 'putih tebal ≥ 14 pt saja'],
            ['pending', 'bg-pending-bg', 'chip menunggu'], ['approved', 'bg-approved-bg', 'chip disetujui'], ['new', 'bg-new-bg', 'chip baru'], ['danger', 'bg-danger-bg', 'chip ditolak, error'],
        ];
        $h2 = 'mb-3 mt-10 font-display text-xl font-bold';
    @endphp

    <nav aria-label="Daftar isi" class="mb-2 flex flex-wrap gap-2 text-sm">
        @foreach (['warna' => 'Token', 'tombol' => 'Tombol', 'form' => 'Formulir', 'kartu' => 'Kartu & status', 'tabel' => 'Tabel', 'feedback' => 'Feedback', 'grafik' => 'Grafik', 'tile' => 'Tile & cincin'] as $anchor => $text)
            <a href="#{{ $anchor }}" class="inline-flex min-h-11 items-center rounded-pill bg-light px-4 font-semibold text-royal hover:bg-line">{{ $text }}</a>
        @endforeach
    </nav>

    <section id="warna" aria-labelledby="h-warna">
        <h2 id="h-warna" class="{{ $h2 }}">Token warna, tipografi, bentuk</h2>
        <ul class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
            @foreach ($swatches as [$name, $bg, $use])
                <li class="overflow-hidden rounded-card bg-white shadow-soft">
                    <div class="h-14 {{ $bg }}"></div>
                    <div class="p-2.5">
                        <p class="text-sm font-semibold">{{ $name }}</p>
                        <p class="text-xs text-muted">{{ $use }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4 grid gap-4 md:grid-cols-2">
            <x-ui.card title="Tipografi">
                <p class="font-display text-3xl font-extrabold">Plus Jakarta Sans 800</p>
                <p class="font-display text-xl font-bold">Judul bagian · 700</p>
                <p class="mt-2">Inter 400 untuk teks dan UI, nyaman dibaca pada ukuran kecil.</p>
                <p class="text-sm text-muted">Teks sekunder (muted), kontras 6,9:1.</p>
                <p class="mt-2 font-semibold tabular-nums">Rp 1.250.000 · 1.111.111 · 0.000.000 (angka tabular lurus)</p>
            </x-ui.card>
            <x-ui.card title="Bentuk dan bayangan">
                <div class="flex flex-wrap items-center gap-4">
                    <div class="grid size-20 place-items-center rounded-control bg-light text-xs font-semibold">control<br>0,75rem</div>
                    <div class="grid size-20 place-items-center rounded-card bg-white text-xs font-semibold shadow-soft">card<br>shadow-soft</div>
                    <div class="grid size-20 place-items-center rounded-card bg-white text-xs font-semibold shadow-raised">raised</div>
                    <div class="bg-hero on-dark grid size-20 place-items-center rounded-card text-xs font-semibold text-white">bg-hero</div>
                </div>
            </x-ui.card>
        </div>
    </section>

    <section id="tombol" aria-labelledby="h-tombol">
        <h2 id="h-tombol" class="{{ $h2 }}">Tombol</h2>
        <x-ui.card>
            <div class="space-y-5">
                @foreach (['primary' => 'Primer', 'accent' => 'Aksen', 'secondary' => 'Sekunder', 'danger' => 'Hapus'] as $variant => $text)
                    <div>
                        <p class="mb-2 text-sm font-semibold text-muted">{{ $variant }}: default · dengan ikon · panah · kecil · disabled · loading</p>
                        <div class="flex flex-wrap items-center gap-3">
                            <x-ui.button :variant="$variant">{{ $text }}</x-ui.button>
                            <x-ui.button :variant="$variant" icon="plus">{{ $text }}</x-ui.button>
                            <x-ui.button :variant="$variant" :arrow="true">{{ $text }}</x-ui.button>
                            <x-ui.button :variant="$variant" size="sm">{{ $text }}</x-ui.button>
                            <x-ui.button :variant="$variant" :disabled="true">{{ $text }}</x-ui.button>
                            <x-ui.button :variant="$variant" :loading="true">{{ $text }}</x-ui.button>
                        </div>
                    </div>
                @endforeach
                <p class="text-sm text-muted">Hover: arahkan kursor. Fokus: tekan Tab. Tombol aksen memakai teks navy (6,75:1), bukan putih.</p>
            </div>
        </x-ui.card>
    </section>

    <section id="form" aria-labelledby="h-form">
        <h2 id="h-form" class="{{ $h2 }}">Formulir</h2>
        <form class="grid gap-4 lg:grid-cols-2" onsubmit="return false">
            <x-ui.card title="Input">
                <div class="space-y-4">
                    <x-ui.input name="demo_name" label="Nama lengkap" hint="Sesuai KTP." :required="true" placeholder="Nama" />
                    <x-ui.input name="demo_search" label="Dengan ikon" icon="magnifying-glass" placeholder="Cari…" />
                    <x-ui.input name="demo_error" label="Email" type="email" error="Format email tidak valid." value="salah@" />
                    <x-ui.input name="demo_disabled" label="Nonaktif" :disabled="true" value="Tidak dapat diubah" />
                    <x-ui.input name="demo_loading" label="Memeriksa ketersediaan" :loading="true" value="user-baru" />
                    <x-ui.input name="demo_pw" label="Password" type="password" icon="lock-closed" value="rahasia-contoh" />
                </div>
            </x-ui.card>
            <x-ui.card title="Select, checkbox, radio, toggle">
                <div class="space-y-4">
                    <x-ui.select name="demo_select" label="Layanan" placeholder="Pilih layanan" :required="true">
                        <option>Facility</option><option>Security</option><option>Support</option><option>Agency</option>
                    </x-ui.select>
                    <x-ui.select name="demo_select_err" label="Site" error="Pilih satu site." placeholder="Pilih site"><option>Site Alfa</option></x-ui.select>
                    <x-ui.select name="demo_select_dis" label="Wilayah (nonaktif)" :disabled="true"><option>Jakarta</option></x-ui.select>

                    <fieldset>
                        <legend class="mb-1 text-sm font-medium">Checkbox</legend>
                        <x-ui.checkbox name="demo_c1" label="Terpilih" :checked="true" />
                        <x-ui.checkbox name="demo_c2" label="Tidak terpilih" />
                        <x-ui.checkbox name="demo_c3" label="Nonaktif" :disabled="true" />
                        <x-ui.checkbox name="demo_c4" label="Dengan error" error="Wajib disetujui." />
                    </fieldset>
                    <fieldset>
                        <legend class="mb-1 text-sm font-medium">Radio</legend>
                        <x-ui.radio name="demo_r" value="a" label="Opsi A" :checked="true" />
                        <x-ui.radio name="demo_r" value="b" label="Opsi B" />
                        <x-ui.radio name="demo_r" value="c" label="Opsi C (nonaktif)" :disabled="true" />
                    </fieldset>
                    <fieldset>
                        <legend class="mb-1 text-sm font-medium">Toggle</legend>
                        <x-ui.toggle name="demo_t1" label="Aktif" :checked="true" />
                        <x-ui.toggle name="demo_t2" label="Mati" />
                        <x-ui.toggle name="demo_t3" label="Nonaktif" :disabled="true" />
                    </fieldset>
                </div>
            </x-ui.card>
        </form>
    </section>

    <section id="kartu" aria-labelledby="h-kartu">
        <h2 id="h-kartu" class="{{ $h2 }}">Kartu, statistik, chip status, progres</h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat-card label="Total karyawan" value="1.234" icon="users" trend="5,2%" direction="up" />
            <x-ui.stat-card label="Tidak hadir hari ini" value="56" icon="user-minus" trend="1,1%" direction="down" />
            <x-ui.stat-card label="Proyek aktif" value="48" icon="briefcase" trend="0%" direction="flat" />
            <x-ui.stat-card label="Rata-rata KPI" :value="null" icon="chart-bar-square" />
        </div>
        <div class="mt-4 grid gap-4 md:grid-cols-2">
            <x-ui.card title="Chip status">
                <div class="flex flex-wrap gap-2">
                    @foreach (App\Support\Ui\StatusTone::cases() as $tone) <x-ui.status-chip :status="$tone" /> @endforeach
                </div>
                <p class="mt-3 text-sm text-muted">Warna selalu bersama ikon dan teks.</p>
            </x-ui.card>
            <x-ui.card title="Progres">
                <div class="space-y-4">
                    <x-ui.progress label="Kelengkapan dokumen" :value="75" />
                    <x-ui.progress label="Onboarding" :value="0" />
                    <x-ui.progress label="Pencapaian KPI" :value="null" />
                </div>
            </x-ui.card>
            <x-ui.card tone="hero" title="Kartu hero">
                <p class="text-on-navy">Gradasi navy ke royal untuk banner dan header; teks putih di atas gelap.</p>
            </x-ui.card>
            <x-ui.card href="#kartu" title="Kartu tautan"><p class="text-sm text-muted">Seluruh kartu dapat difokus dan diklik (hover: bayangan naik).</p></x-ui.card>
        </div>
    </section>

    <section id="tabel" aria-labelledby="h-tabel">
        <h2 id="h-tabel" class="{{ $h2 }}">Tabel data</h2>
        <p class="mb-3 text-sm text-muted">Fungsional (GET): coba cari "alfa", filter status, urutkan kolom, ganti halaman, lalu reset.</p>
        <x-ui.data-table caption="Contoh data karyawan" :columns="$columns" :rows="$rows" :search="$search" :sort="$sort" :direction="$direction" :active-filters="$activeFilters">
            <x-slot:filters>
                <div class="w-44">
                    <x-ui.select name="status" label="Status" placeholder="Semua status">
                        @foreach (App\Support\Ui\StatusTone::cases() as $tone)
                            <option value="{{ $tone->value }}" @selected($status === $tone->value)>{{ $tone->label() }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
            </x-slot:filters>
        </x-ui.data-table>

        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            <div>
                <p class="mb-2 text-sm font-semibold text-muted">Loading</p>
                <x-ui.data-table caption="Memuat" :columns="$columns" :rows="$emptyRows" :loading="true" />
            </div>
            <div>
                <p class="mb-2 text-sm font-semibold text-muted">Error jaringan/server (dengan ID referensi)</p>
                <x-ui.data-table caption="Galat" :columns="$columns" :rows="$emptyRows" error="Data tidak dapat dimuat. Coba lagi beberapa saat." error-reference="REF-7F3A91" />
            </div>
            <div>
                <p class="mb-2 text-sm font-semibold text-muted">Belum ada data</p>
                <x-ui.data-table caption="Kosong" :columns="$columns" :rows="$emptyRows">
                    <x-slot:emptyAction><x-ui.button icon="plus" size="sm">Tambah data</x-ui.button></x-slot:emptyAction>
                </x-ui.data-table>
            </div>
            <div>
                <p class="mb-2 text-sm font-semibold text-muted">Filter tanpa hasil</p>
                <x-ui.data-table caption="Tanpa hasil" :columns="$columns" :rows="$emptyRows" search="zzz" />
            </div>
        </div>
    </section>

    <section id="feedback" aria-labelledby="h-feedback">
        <h2 id="h-feedback" class="{{ $h2 }}">Feedback, state kosong, konfirmasi</h2>
        <div class="grid gap-4 lg:grid-cols-2">
            <div class="space-y-3">
                <x-ui.alert title="Penyimpanan gagal" reference="REF-7F3A91">Periksa koneksi lalu coba lagi.</x-ui.alert>
                <x-ui.alert variant="success" title="Tersimpan" reference="TRX-000123">Perubahan sudah disimpan.</x-ui.alert>
                <x-ui.alert variant="info">Periode payroll ini terkunci; koreksi lewat adjustment.</x-ui.alert>
            </div>
            <div class="space-y-4">
                <x-ui.card><x-ui.empty-state variant="no-data"><x-ui.button size="sm" icon="plus">Tambah data</x-ui.button></x-ui.empty-state></x-ui.card>
                <x-ui.card><x-ui.empty-state variant="no-results"><x-ui.button size="sm" variant="secondary" icon="x-mark">Reset filter</x-ui.button></x-ui.empty-state></x-ui.card>
            </div>
        </div>
        <x-ui.card class="mt-4" title="Dialog konfirmasi">
            <p class="mb-3 text-sm text-muted">Aksi destruktif: nama objek, dampak, alasan. Esc menutup; fokus kembali ke tombol.</p>
            <div class="flex flex-wrap gap-3">
                <x-ui.modal-confirm id="demo-delete" name="Template Kontrak PKWT v2" impact="Template dinonaktifkan; kontrak yang sudah dibuat tidak berubah."
                                    title="Nonaktifkan template?" confirm-label="Nonaktifkan">
                    <x-slot:trigger><x-ui.button variant="danger" icon="trash">Nonaktifkan</x-ui.button></x-slot:trigger>
                </x-ui.modal-confirm>
                <x-ui.modal-confirm id="demo-publish" name="Batch payroll November 2026" impact="Slip gaji terbit ke karyawan dan batch terkunci."
                                    title="Terbitkan batch?" confirm-label="Terbitkan" variant="primary" :reason="false">
                    <x-slot:trigger><x-ui.button icon="paper-airplane">Terbitkan</x-ui.button></x-slot:trigger>
                </x-ui.modal-confirm>
            </div>
        </x-ui.card>
    </section>

    <section id="grafik" aria-labelledby="h-grafik">
        <h2 id="h-grafik" class="{{ $h2 }}">Grafik (Chart.js)</h2>
        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="Distribusi tenaga kerja"><x-ui.chart-donut title="Distribusi tenaga kerja per kelompok layanan" :segments="$donut" center-label="Karyawan" /></x-ui.card>
            <x-ui.card title="Tren kehadiran 7 hari"><x-ui.chart-line title="Tren kehadiran 7 hari" :labels="$lineLabels" :values="$lineValues" series-label="Kehadiran" :min="80" :max="100" /></x-ui.card>
            <x-ui.card title="Donut tanpa data"><x-ui.chart-donut title="Kosong" :segments="[]" /></x-ui.card>
            <x-ui.card title="Garis tanpa data"><x-ui.chart-line title="Kosong" :labels="$lineLabels" :values="[null, null]" /></x-ui.card>
        </div>
    </section>

    <section id="tile" aria-labelledby="h-tile">
        <h2 id="h-tile" class="{{ $h2 }}">Feature tile dan cincin kehadiran</h2>
        <div class="grid gap-4 md:grid-cols-2">
            <x-ui.card title="Feature tile">
                <div class="grid grid-cols-4 gap-2.5">
                    <x-ui.feature-tile label="Absensi" icon="map-pin" href="#tile" :active="true" />
                    <x-ui.feature-tile label="Jadwal" icon="calendar-days" href="#tile" />
                    <x-ui.feature-tile label="Pengajuan" icon="paper-airplane" href="#tile" badge="3" />
                    <x-ui.feature-tile label="Kontrak (belum ada)" icon="document-check" />
                </div>
            </x-ui.card>
            <x-ui.card title="Cincin kehadiran">
                <div class="flex flex-wrap items-center gap-6">
                    <div class="on-dark rounded-card bg-navy p-4"><x-ui.attendance-ring :value="94" label="Kehadiran bulan ini" /></div>
                    <x-ui.attendance-ring :value="62.5" tone="light" label="Kehadiran" />
                    <x-ui.attendance-ring :value="null" tone="light" label="Kehadiran" />
                </div>
            </x-ui.card>
        </div>
    </section>
</x-layouts.management>
