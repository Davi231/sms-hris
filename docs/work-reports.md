# WRK: laporan kerja

Modul: `app/Modules/Work` (kode PRD `WRK`). Nilai yang belum diputuskan (DEC-03, DEC-08) ada di `docs/decisions.md`.

## Model
- `work_reports`: satu per karyawan, template, dan tanggal kerja (dilepas bila ditolak). Menyimpan versi template, penempatan, proyek, site.
- `work_report_versions`: satu per revisi. Isi revisi yang sudah dikirim tidak berubah.
- `work_report_photos`: milik satu revisi; berkas privat di disk `work`, disandi ulang (metadata dibuang), tidak dihapus otomatis.

## Alur
Draf → kirim (`in_review`) → disetujui / dikembalikan / ditolak. Dikembalikan → simpan membuat revisi baru → kirim ulang.

- Template yang tampil = `FormResolver` pada tanggal kerja. Tanggal: hari ini sampai `wrk.backdate_max_days` (1) hari ke belakang menurut zona site; revisi sesudah dikembalikan boleh kapan saja.
- Draf hanya memeriksa isian yang ada; yang tidak sah tidak disimpan dan dilaporkan. Kirim memeriksa field wajib dan jumlah foto.
- Satu formulir: isian, foto, dan lepas foto. Tiap foto diproses sendiri; berkas yang sama dilewati.
- Review lewat mesin persetujuan (`wrk.report`, `WRK.review`), tombolnya di halaman laporan. Pemilik tidak memeriksa laporannya sendiri.

## Dipakai modul lain
KPI: `WorkReportReader::approved($employeeIds, $dari, $sampai)` memberi hanya laporan disetujui, dengan versi template dan isian per kunci field.

## Akses
| Tindakan | Izin |
|---|---|
| Isi, kirim, lihat milik sendiri | `WRK.submit` / `WRK.view` scope `own` |
| Daftar, rekap, rincian, foto (diaudit) | `WRK.view` menurut scope |
| Setujui, kembalikan, tolak | `WRK.review` |
| Ekspor CSV (diaudit) | `WRK.export` |

## Belum dikerjakan
- Frekuensi selain harian, pengingat, persentase kepatuhan (KPI).
- Unggah offline atau bertahap dengan indikator per berkas.
- Menarik laporan yang sudah dikirim.
- Skenario uji bersamaan MySQL (ditunda ke gerbang Fase 3).

## Yang perlu dijalankan
```bash
php artisan migrate
php artisan db:seed      # permission, domain audit "work", workflow wrk.report
npm run build
```
PHP: `upload_max_filesize` minimal 6M dan `post_max_size` minimal 40M, karena beberapa foto dikirim sekaligus.
