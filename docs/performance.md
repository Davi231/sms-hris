# PER: penilaian kinerja bulanan

Modul: `app/Modules/Performance` (kode PRD `PER`). Nilai yang belum diputuskan (DEC-03, DEC-08) ada di `docs/decisions.md`.

## Model
- `per_reviews`: satu per karyawan per bulan, di atas satu penilaian KPI. `published_revision` = revisi yang dilihat karyawan.
- `per_review_versions`: satu per revisi, memuat salinan hasil KPI, nilai manual, alasan, feedback, rencana perbaikan, bukti. Yang dikembalikan, terbit, atau digantikan terkunci.
- `per_private_notes`: catatan privat per penulis per revisi.
- Berkas bukti privat di disk `performance` (PDF atau gambar yang disandi ulang, maks. 5 MB); tidak dihapus otomatis.

## Alur
| Dari → ke | Pelaku (izin) |
|---|---|
| Dibuat sebagai Draf dari KPI Final | Performance Admin (`PER.assign`) |
| Draf → Diajukan | Performance Admin (`PER.submit`) |
| Diajukan → Direviu (isi nilai dan feedback) | atasan (`PER.review`) |
| Direviu → Disetujui atau Dikembalikan | HR Manager (`PER.approve`), lewat mesin persetujuan `per.review` |
| Disetujui → Dipublikasikan | HR Manager (`PER.publish`) |

- Dikembalikan membuat revisi baru untuk reviewer.
- Pembuat, pengaju, penulis reviu, dan karyawan yang dinilai tidak dapat menyetujui. Tidak ada yang mengelola penilaiannya sendiri.
- KPI direvisi atau dibuka lagi: pengajuan, persetujuan, dan publikasi ditahan. Yang menunggu persetujuan dikembalikan dulu; revisi baru memakai KPI Final terbaru.
- Sengketa atau koreksi: `PER.assign` membuat revisi baru beralasan. Hasil terbit lama tetap tampil sampai yang baru terbit.
- Nilai manual tampil berdampingan dengan skor KPI, tidak digabung.

## Yang terlihat
| Isi | Karyawan (sesudah terbit) | Pemegang `PER.view` dalam scope | Penulis | Pemegang `PER.approve` |
|---|---|---|---|---|
| Skor dan rincian KPI | ya (tanpa catatan perhitungan) | ya | ya | ya |
| Nilai manual, alasan, feedback, rencana | ya | ya | ya | ya |
| Catatan privat | tidak | tidak | miliknya | ya |
| Bukti | tidak | tidak | yang ia unggah | ya |

## Dipakai modul lain
`PerformanceReader::published($employeeIds, 'YYYY-MM')` hanya memberi hasil terbit. Tidak ada insentif atau potongan.

## Belum dikerjakan
- Insentif (aturan belum disetujui), pengajuan sengketa oleh karyawan di sistem, penilaian 360°, predikat, ekspor, dasbor.
- Membatalkan penilaian yang keliru dibuat.
- Skenario uji bersamaan MySQL (gerbang Fase 3).

## Yang perlu dijalankan
```bash
php artisan migrate
php artisan db:seed      # permission, domain audit "performance", workflow per.review
npm run build
```
