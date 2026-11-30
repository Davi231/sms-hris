# AST: aset

- `/assets`: inventaris (unit bernomor atau barang habis pakai berstok), serah terima ke karyawan atau site, pengembalian, rekap stok dan aset yang masih dipegang. Karyawan melihat miliknya di `/employee/assets`.
- Satu unit hanya punya satu pemegang aktif (dijaga di database). Habis pakai mengurangi stok dan tidak dianggap pinjaman.
- Rusak atau hilang wajib berita acara (lampiran opsional, privat). Tidak ada potongan gaji otomatis.
- Scope: site atau wilayah aset; aset tanpa site hanya untuk scope perusahaan.

Belum dikerjakan: impor inventaris, tanda terima digital, penyusutan, ekspor.
