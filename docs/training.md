# TRN: pelatihan dan sertifikat

- `/training`: master pelatihan (topik, penyelenggara, masa berlaku, jabatan yang mewajibkan), jadwal, peserta, hasil, sertifikat, dan kesiapan kerja. Karyawan: `/employee/training`.
- Perpanjangan membuat sertifikat baru yang menunjuk yang lama; riwayat tidak ditimpa.
- `trn:remind` (harian) memberi tahu pemegang dan penerbit saat sertifikat akan atau sudah berakhir (`trn.expiry_reminder_days`, 30).
- Sertifikat kedaluwarsa **tidak** memblokir penempatan (kebijakan belum ada, TODO-DEC-09).

Belum dikerjakan: sertifikat cetak buatan sistem, biaya pelatihan, ekspor.
