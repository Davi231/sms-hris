<?php

return [

    'app' => [
        'name' => 'SMS HRIS',
        'company' => 'PT Sadawira Multi Solusi',
        'tagline' => 'Human Resource & Workforce Management System',
    ],

    'portal' => [
        'management' => 'Management',
        'employee' => 'Karyawan',
        'career' => 'Karier',
    ],

    'nav' => [
        'main' => 'Navigasi utama',
        'breadcrumb' => 'Jejak halaman',
        'quick_access' => 'Akses cepat',
        'coming_soon' => 'Segera hadir',

        'management' => [
            'dashboard' => 'Dashboard',
            'inbox' => 'Kotak Masuk',
            'people_organization' => 'Orang & Organisasi',
            'clients_projects' => 'Klien & Proyek',
            'time' => 'Waktu',
            'work_kpi' => 'Pekerjaan & KPI',
            'recruitment' => 'Rekrutmen',
            'compensation' => 'Kompensasi',
            'hr_administration' => 'Administrasi HR',
            'helpdesk' => 'Helpdesk',
            'reports' => 'Laporan',
            'settings' => 'Pengaturan',
            'guide' => 'Panduan',
        ],

        'employee' => [
            'home' => 'Beranda',
            'activity' => 'Aktivitas',
            'attendance' => 'Absensi',
            'schedule' => 'Jadwal',
            'work_report' => 'Laporan Kerja',
            'requests' => 'Pengajuan',
            'kpi' => 'KPI',
            'payroll_tax' => 'Payroll & Pajak',
            'contracts' => 'Kontrak',
            'helpdesk' => 'Helpdesk',
            'profile' => 'Profil',
            'inbox' => 'Kotak Masuk',
        ],

        'career' => [
            'jobs' => 'Lowongan',
            'job_detail' => 'Detail Lowongan',
            'apply' => 'Lamar',
            'my_applications' => 'Lamaran Saya',
            'profile' => 'Profil',
        ],
    ],

    'actions' => [
        'cancel' => 'Batal',
        'collapse_menu' => 'Ciutkan menu',
        'sign_in' => 'Masuk',
        'open_menu' => 'Buka menu',
        'close_menu' => 'Tutup menu',
        'skip_to_content' => 'Lewati ke konten utama',
    ],

    'status' => [
        'pending' => 'Menunggu',
        'approved' => 'Disetujui',
        'new' => 'Baru',
        'rejected' => 'Ditolak',
    ],

    'ui' => [
        'loading' => 'Memuat…',
        'required' => 'wajib diisi',
        'unavailable' => 'Belum tersedia',
        'trend_up' => 'naik',
        'trend_down' => 'turun',
        'trend_flat' => 'tidak berubah',
        'show_password' => 'Tampilkan password',
        'hide_password' => 'Sembunyikan password',
        'reference_id' => 'ID referensi: :id',
        'transaction_id' => 'ID transaksi: :id',
        'error_title' => 'Terjadi kesalahan',
        'empty_no_data_title' => 'Belum ada data',
        'empty_no_data_body' => 'Data akan muncul di sini setelah dibuat.',
        'empty_no_results_title' => 'Tidak ada hasil',
        'empty_no_results_body' => 'Tidak ada data yang cocok dengan filter. Ubah kata kunci atau reset filter.',
        'search' => 'Cari',
        'search_placeholder' => 'Cari…',
        'search_global_placeholder' => 'Cari karyawan, proyek, atau laporan…',
        'notifications' => 'Notifikasi',
        'job_search' => 'Cari lowongan',
        'job_search_placeholder' => 'Cari posisi pekerjaan…',
        'apply' => 'Terapkan',
        'all' => 'Semua',
        'choose' => 'Pilih…',
        'toggle_branch' => 'Buka atau tutup cabang :name',
        'reset_filters' => 'Reset filter',
        'sort_by' => 'Urutkan menurut :column',
        'results_none' => '0 hasil',
        'showing' => 'Menampilkan :from–:to dari :total hasil',
        'pagination' => 'Halaman hasil',
        'previous' => 'Sebelumnya',
        'next' => 'Berikutnya',
        'page_of' => 'Halaman :page dari :last',
        'object' => 'Objek',
        'impact' => 'Dampak',
        'reason' => 'Alasan',
        'reason_hint' => 'Alasan dicatat di audit log (minimal 5 karakter).',
        'chart_unavailable' => 'Data grafik belum tersedia untuk periode ini.',
    ],

    'errors' => [
        'check_fields' => 'Periksa isian berikut',
        'stale' => 'Data ini sudah diubah pengguna lain sejak Anda membukanya, sehingga simpanan Anda dibatalkan. Periksa data terbaru di halaman ini, lalu simpan lagi.',
        'home' => 'Ke beranda',
        '403' => ['title' => 'Akses ditolak', 'body' => 'Anda tidak memiliki izin untuk membuka halaman ini.'],
        '404' => ['title' => 'Halaman tidak ditemukan', 'body' => 'Halaman yang Anda cari tidak ada atau tidak tersedia untuk akun Anda.'],
        '419' => ['title' => 'Sesi berakhir', 'body' => 'Halaman kedaluwarsa. Muat ulang halaman lalu coba lagi.'],
        '500' => ['title' => 'Terjadi kesalahan di server', 'body' => 'Tindakan Anda mungkin belum tersimpan. Periksa dulu datanya sebelum mengulang, dan sertakan ID referensi saat melapor.'],
        '429' => ['title' => 'Terlalu banyak permintaan', 'body' => 'Tunggu sebentar sebelum mencoba lagi.'],
    ],

    'people' => [
        'employees' => 'Karyawan',
        'organization' => 'Organisasi',
    ],

    'clients' => [
        'clients' => 'Klien',
        'projects' => 'Proyek',
        'sites' => 'Site',
        'placements' => 'Penempatan',
        'manpower' => 'Kebutuhan Tenaga',
    ],

    'attendance' => [
        'daily' => 'Harian',
        'recap' => 'Rekap',
        'corrections' => 'Koreksi',
        'import' => 'Impor',
        'policies' => 'Kebijakan',
    ],

    'leave' => [
        'requests' => 'Permintaan',
        'calendar' => 'Kalender',
        'balances' => 'Saldo',
        'types' => 'Jenis cuti',
        'recap' => 'Rekap',
    ],

    'overtime' => [
        'requests' => 'Permintaan',
        'export' => 'Ekspor payroll',
    ],

    'module_tabs' => [
        'pay' => 'Payroll',
        'tax' => 'Pajak',
        'ben' => 'Benefit',
        'rei' => 'Reimbursement',
        'onb' => 'Onboarding',
        'ctr' => 'Kontrak',
        'documents' => 'Dokumen',
        'off' => 'Offboarding',
        'trn' => 'Pelatihan',
        'ast' => 'Aset',
        'ats' => 'Lowongan',
        'asm' => 'Asesmen',
    ],

    'portals' => [
        'client' => 'Portal Klien',
    ],

    'requests' => [
        'reimbursement' => 'Klaim',
        'leave' => 'Cuti',
        'overtime' => 'Lembur',
    ],

    'home' => [
        'greeting' => 'Halo, :name!',
        'month_title' => 'Kehadiran Bulan Ini',
        'work_days' => ':count Hari Kerja',
        'ratio' => ':present dari :scheduled hari berjadwal',
        'no_rate' => 'Persentase belum tersedia',
        'today_shift' => 'Shift hari ini: :time',
        'today_off' => 'Hari ini libur',
        'no_schedule_today' => 'Belum ada jadwal hari ini',
        'menu_title' => 'Menu Utama',
        'schedule_title' => 'Jadwal Kerja',
        'see_all' => 'Lihat semua',
        'no_next_shift' => 'Belum ada jadwal terbit',
        'unlinked_title' => 'Akun belum terhubung',
        'unlinked_body' => 'Akun ini belum terhubung ke data karyawan. Hubungi HR.',
    ],

    'work' => [
        'performance' => 'Penilaian kinerja',
        'kpi' => 'Penilaian KPI',
        'kpi_templates' => 'Template KPI',
        'reports' => 'Laporan kerja',
        'templates' => 'Template laporan',
        'applicable' => 'Berlaku untuk karyawan',
    ],

    'time' => [
        'overtime' => 'Lembur',
        'leave' => 'Cuti',
        'attendance' => 'Absensi',
        'schedules' => 'Jadwal',
        'publish' => 'Publikasi',
        'templates' => 'Template shift',
        'patterns' => 'Pola & libur',
        'import' => 'Impor',
    ],

    'settings' => [
        'config' => 'Konfigurasi',
        'title' => 'Pengaturan',
        'access' => 'Akses & peran',
        'workflows' => 'Alur persetujuan',
        'notifications' => 'Notifikasi',
        'audit' => 'Audit',
    ],

    'feedback' => [
        'denied' => 'Anda tidak berwenang melakukan tindakan ini.',
        'duplicate' => 'Permintaan ini sudah diproses.',
    ],

    'locale' => [
        'switch' => 'Ganti bahasa',
        'id' => 'Bahasa Indonesia',
        'en' => 'English',
    ],

];
