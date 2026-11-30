<?php

return [
    'start' => [
        'title' => 'Mulai memakai aplikasi',
        'summary' => 'Masuk, ganti password, dan menu bawah.',
        'steps' => [
            'Masuk dengan username atau email dan password dari HR.',
            'Bila diminta, buat password baru terlebih dahulu.',
            'Menu bawah: Beranda, Aktivitas, Kotak Masuk, dan Profil.',
            'Fitur lain dibuka dari "Menu Utama" di Beranda.',
            'Ganti password kapan saja dari Profil.',
            'Keluar: buka Profil, lalu tekan "Keluar". Selalu keluar di perangkat bersama.',
        ],
        'notes' => ['Lupa password: hubungi HR atau administrator.', 'Jangan memberikan password kepada siapa pun.'],
    ],
    'home' => [
        'title' => 'Beranda',
        'summary' => 'Ringkasan kehadiran dan jadwal hari ini.',
        'steps' => [
            'Lingkaran persentase menunjukkan kehadiran bulan ini.',
            'Lihat shift hari ini, lalu tekan Clock In untuk membuka absensi.',
            '"Menu Utama" membuka Absensi, Jadwal, Laporan Kerja, Pengajuan, dan lainnya.',
            'Kartu "Jadwal Kerja" menunjukkan shift berikutnya dan lokasinya.',
        ],
    ],
    'attendance' => [
        'title' => 'Absensi (Clock In dan Clock Out)',
        'summary' => 'Cara absen masuk dan pulang, serta mengajukan koreksi.',
        'steps' => [
            'Buka Absensi dan izinkan akses lokasi saat ponsel atau browser memintanya.',
            'Bila diminta foto selfie, ambil foto wajah Anda saat itu.',
            'Tekan "Clock In" saat mulai bekerja.',
            'Tekan "Clock Out" saat selesai, dari halaman yang sama.',
            'Lupa absen atau jam salah: "Ajukan koreksi", isi tanggal dan jam, alasan, dan lampirkan bukti.',
            'Cek "Riwayat 14 hari" dan "Permintaan koreksi saya".',
        ],
        'notes' => [
            'Clock in dibuka menjelang jam shift dan hanya bila jadwal Anda sudah diterbitkan.',
            'Hari libur dan hari cuti yang disetujui tidak dapat clock in.',
            'Di luar radius site, absensi ditandai untuk ditinjau atau ditolak sesuai pengaturan.',
            'Waktu yang dipakai adalah waktu server, bukan jam ponsel. Lokasi hanya diambil saat absensi.',
            'Untuk shift malam, tanggal kerja adalah tanggal saat shift dimulai.',
        ],
    ],
    'schedule' => [
        'title' => 'Jadwal',
        'summary' => 'Melihat shift yang sudah diterbitkan.',
        'steps' => [
            'Buka Jadwal dari Menu Utama.',
            'Geser periode untuk melihat hari sebelumnya atau berikutnya.',
            'Perhatikan jam, lokasi, dan tanda "Diperbarui".',
        ],
        'notes' => ['Bila jadwal kosong atau salah, hubungi supervisor atau admin jadwal.'],
    ],
    'work_report' => [
        'title' => 'Laporan Kerja',
        'summary' => 'Mengisi dan mengirim laporan harian.',
        'steps' => [
            'Buka Laporan Kerja, pilih tanggal, lalu "Isi laporan".',
            'Lengkapi isian dan tambahkan foto sesuai jumlah yang diminta.',
            '"Simpan draf" bila belum selesai.',
            '"Kirim laporan" untuk diperiksa.',
            'Bila dikembalikan, baca catatan pemeriksa, perbaiki, lalu kirim lagi.',
        ],
        'notes' => ['Laporan punya batas waktu pengisian setelah tanggal kerja.'],
    ],
    'leave' => [
        'title' => 'Cuti dan izin',
        'summary' => 'Mengajukan cuti dan memantau saldonya.',
        'steps' => [
            'Buka Pengajuan, pilih tab Cuti.',
            'Periksa saldo Anda.',
            '"Ajukan cuti": jenis, tanggal mulai dan selesai, alasan, dan lampiran bila diwajibkan.',
            'Tekan "Ajukan", lalu pantau status di "Permintaan saya".',
            'Yang masih menunggu dapat dibatalkan dengan "Tarik permintaan"; yang dikembalikan diperbaiki lalu dikirim ulang.',
        ],
        'notes' => ['Hari libur terjadwal tidak dihitung. Saldo diberikan oleh HR.'],
    ],
    'overtime' => [
        'title' => 'Lembur',
        'summary' => 'Mengajukan rencana lembur dan mencatat realisasinya.',
        'steps' => [
            'Buka Pengajuan, pilih tab Lembur.',
            '"Ajukan lembur": tanggal, jam mulai dan selesai, alasan, lalu "Kirim".',
            'Tunggu persetujuan.',
            'Setelah lembur, lakukan Clock Out, lalu "Catat realisasi". Bila absensi tidak mencakup, isi jam sebenarnya dan lampirkan bukti.',
            'Tunggu verifikasi atasan.',
        ],
        'notes' => ['Hanya lembur yang sudah diverifikasi yang masuk perhitungan gaji.'],
    ],
    'reimbursement' => [
        'title' => 'Klaim biaya (reimbursement)',
        'summary' => 'Mengganti biaya kerja yang Anda bayar lebih dulu.',
        'steps' => [
            'Buka Pengajuan, pilih tab Klaim.',
            '"Ajukan klaim": kategori, tanggal biaya, nominal, keterangan, dan bukti (PDF, JPG, PNG).',
            'Tekan "Ajukan" dan pantau statusnya.',
            'Bila dikembalikan, perbaiki lalu "Ajukan ulang".',
        ],
        'notes' => ['Satu bukti hanya dapat dibayar sekali.'],
    ],
    'kpi' => [
        'title' => 'KPI dan hasil kinerja',
        'summary' => 'Melihat target dan hasil penilaian Anda.',
        'steps' => [
            'Buka KPI untuk melihat target bulan berjalan.',
            'Setelah dipublikasikan, angka aktual dan skor tampil.',
            'Tekan "Lihat hasil penilaian" untuk umpan balik dan rencana perbaikan.',
        ],
        'notes' => ['Hasil yang belum dipublikasikan belum dapat dilihat.'],
    ],
    'payslip' => [
        'title' => 'Slip gaji',
        'summary' => 'Membuka dan mengunduh slip.',
        'steps' => [
            'Buka Payroll & Pajak dari Menu Utama.',
            'Pilih periode untuk melihat rincian.',
            'Tekan "Unduh PDF" bila perlu menyimpannya.',
        ],
        'notes' => ['Slip tampil setelah dipublikasikan. Pertanyaan tentang gaji dikirim lewat Helpdesk kategori gaji.'],
    ],
    'tax_benefit' => [
        'title' => 'Pajak dan benefit',
        'summary' => 'Data pajak dan kepesertaan program Anda.',
        'steps' => [
            'Dari halaman Payroll & Pajak, buka Pajak atau Benefit.',
            'Periksa nilai per periode dan nomor kepesertaan.',
            'Bila ada yang tidak sesuai, kirim tiket Helpdesk.',
        ],
    ],
    'contracts' => [
        'title' => 'Kontrak',
        'summary' => 'Membaca kontrak kerja Anda.',
        'steps' => [
            'Buka Kontrak dari Menu Utama.',
            'Pilih kontrak untuk melihat isi dan masa berlakunya.',
            'Unduh bila Anda perlu menyimpannya.',
        ],
        'notes' => ['Kontrak tampil setelah dikirim HR.'],
    ],
    'documents' => [
        'title' => 'Dokumen Saya',
        'summary' => 'Dokumen yang diterbitkan untuk Anda.',
        'steps' => [
            'Buka Aktivitas, lalu "Dokumen Saya".',
            'Pilih dokumen untuk membuka atau mengunduhnya.',
        ],
        'notes' => ['Tautan unduh hanya berlaku sebentar dan hanya untuk Anda.'],
    ],
    'assets' => [
        'title' => 'Aset Saya',
        'summary' => 'Seragam dan alat yang Anda pegang.',
        'steps' => [
            'Buka Aktivitas, lalu "Aset Saya".',
            'Periksa daftar barang yang tercatat atas nama Anda.',
            'Kembalikan atau laporkan kerusakan kepada petugas aset.',
        ],
    ],
    'training' => [
        'title' => 'Pelatihan Saya',
        'summary' => 'Jadwal pelatihan dan sertifikat.',
        'steps' => [
            'Buka Aktivitas, lalu "Pelatihan Saya".',
            'Lihat pelatihan yang ditugaskan dan jadwalnya.',
            'Unduh sertifikat dan perhatikan masa berlakunya.',
        ],
    ],
    'offboarding' => [
        'title' => 'Proses Keluar',
        'summary' => 'Status bila ada proses keluar atas nama Anda.',
        'steps' => [
            'Buka Aktivitas, lalu "Proses Keluar".',
            'Periksa hari kerja terakhir dan checklist.',
            'Simpan slip dan dokumen yang Anda perlukan sebelum hari kerja terakhir.',
        ],
        'notes' => ['Akun dimatikan sesudah hari kerja terakhir.'],
    ],
    'helpdesk' => [
        'title' => 'Helpdesk',
        'summary' => 'Bertanya atau melaporkan kendala.',
        'steps' => [
            'Buka Helpdesk, lalu "Buat tiket".',
            'Pilih kategori, isi judul dan pesan, lampirkan berkas bila perlu, lalu "Kirim".',
            'Balas bila petugas meminta informasi.',
            'Setelah selesai, tutup tiket, atau buka kembali bila masalahnya belum beres.',
        ],
        'notes' => ['Gunakan kategori keluhan rahasia untuk hal yang sensitif.'],
    ],
    'inbox' => [
        'title' => 'Kotak Masuk',
        'summary' => 'Pemberitahuan tentang pengajuan dan jadwal Anda.',
        'steps' => [
            'Buka Kotak Masuk dari menu bawah atau ikon lonceng.',
            'Tekan "Buka" untuk menuju halaman terkait.',
            'Gunakan "Tandai semua dibaca" bila sudah selesai.',
        ],
    ],
];
