# ESS: layanan mandiri karyawan

- **Beranda** (`/employee`): kehadiran, jadwal, pintasan, dan pemberitahuan belum dibaca (tanpa nominal).
- **Aktivitas** (`/employee/activity`, menu bawah): laporan kerja, cuti, lembur, koreksi absensi, perubahan data, dan tiket milik sendiri; status dibaca langsung dari modul sumber.
- **Dokumen Saya** (`/employee/documents`): slip terbit, kontrak terkirim/ditandatangani, penilaian terbit, KPI final, berkas milik sendiri (unduh lewat tautan DOC berumur pendek).
- **Profil dan inbox** memakai halaman EMP dan NTF yang sudah ada; **helpdesk** lihat `docs/helpdesk.md`.
- Tiap bagian hanya disiapkan bila izin modulnya ada pada data sendiri; tidak ada parameter karyawan di URL. Izin halaman: `ESS.view`.

Belum diuji: tampilan 360/390 px.
