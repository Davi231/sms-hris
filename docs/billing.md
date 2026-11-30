# BIL: billing jasa (P2)

- `/billing`: tarif per proyek (opsional per jabatan) bertanggal efektif; satu invoice reguler per proyek dan bulan.
- Perhitungan `bil-1`, **hanya sesudah bulannya berakhir**: orang-bulan = karyawan unik yang ditempatkan (tanpa prorata); orang-hari = absensi hadir yang tidak ditolak dan tidak menunggu review. Karyawan yang pindah proyek, jabatan, atau site pada bulan itu tidak ditagih orang-bulan otomatis: tambahkan baris manual, lalu konfirmasi dengan keterangan.
- Siapa pun yang membuat atau mengubah invoice (juga baris yang kemudian dicabut) tidak dapat mereview atau menyetujuinya; penyetuju harus memegang `BIL.view`.
- Invoice berpenyesuaian aktif tidak dapat dibatalkan sebelum penyesuaiannya dibatalkan; penyesuaian tidak terbit bila asalnya batal. Tanpa tarif atau data belum diputuskan: diblokir, tidak ada angka tebakan. **Tanpa pajak.**
- Alur: draf → terhitung → direviu (orang lain) → disetujui (`bil.invoice`) → terbit (nomor `bil.number_format`) → dibayar, atau batal beralasan.
- Invoice terbit tidak berubah walau tarif berganti; koreksi lewat invoice penyesuaian yang menunjuk invoice asal. Ekspor PDF/CSV hanya sesudah terbit.
- Sementara (TODO-DEC-09): satuan, prorata, format nomor. Dokumen berbahasa Indonesia (TODO-DEC-06).

Belum dikerjakan: pajak, termin dan jatuh tempo, penagihan otomatis, integrasi akuntansi (di luar scope).
