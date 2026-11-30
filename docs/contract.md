# CTR: kontrak kerja

Modul: `app/Modules/Contract`. Nilai sementara DEC-06 dan DEC-08 ada di `docs/decisions.md`.

- Template berversi disahkan lewat `ctr.template`; versi yang sah tidak diubah. Placeholder tercantum di halaman template.
- Kontrak dibuat massal dari template sah; variabel kosong ditandai dan memblokir pengajuan.
- Disetujui (`ctr.contract`): nomor unik, isi dibekukan (data dan isi disimpan terenkripsi). Revisi = kontrak baru.
- Disetujui → terkirim → ditandatangani (hanya dengan bukti). Aktif/berakhir diturunkan dari tanggal.
- Template berisi gaji atau NIK hanya dapat dibuat, dibaca, diunduh oleh pemegang grant field `employee.salary` / `employee.nik`. **Belum ada role bawaan yang memegangnya.**
- Unduhan PDF/DOCX teks sederhana (tanpa kop resmi, TODO-ASSET), diaudit. Karyawan melihat miliknya setelah terkirim.
- Pengingat: `php artisan ctr:remind` (terjadwal harian; butuh `schedule:run` di server), `ctr.expiry_reminder_days` hari sebelum berakhir.
- Gaji diisi per kontrak; belum diambil dari struktur gaji payroll.
