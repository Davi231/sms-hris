# CPT: portal klien (P2)

- Akun dibuat admin seperti pengguna lain, lalu diberi role **Client PIC** dengan scope **proyek atau site**. Scope lain (perusahaan, unit, wilayah) sengaja tidak menampilkan apa pun. Akses berakhir saat penugasan dicabut.
- `/client`: pemenuhan tenaga kerja, ringkasan kehadiran per site, penempatan (dan ekspor CSV), laporan kerja berstatus disetujui (tanpa isi dan foto), serta evaluasi layanan. Tanpa NIK, gaji, rekening, atau dokumen.
- Nama karyawan **disembunyikan** (nomor karyawan) sampai `cpt.show_employee_names` diaktifkan (TODO-DEC-09).
- Evaluasi ditanggapi di `/client-feedback` (`CPT.review`).

Belum dikerjakan: undangan lewat email, unduh laporan kerja, grafik.
