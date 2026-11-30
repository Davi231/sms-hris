# KPI: penilaian kinerja bulanan

Modul: `app/Modules/Kpi` (kode PRD `KPI`). Nilai yang belum diputuskan (DEC-03, DEC-08) ada di `docs/decisions.md`. Belum ada template bawaan.

## Model
- `kpi_templates` dan `kpi_template_versions`: versi aktif terkunci; perubahan lewat draf versi baru. Template dipensiunkan, tidak dihapus.
- `kpi_indicators`: nama, satuan, bobot, arah, sumber; kunci tetap antar versi.
- `kpi_assessments`: satu per karyawan per bulan (dilepas bila dibatalkan); versi template dan penempatan dipin.
- `kpi_targets`: berversi dan bertanggal efektif; dipakai yang efektif terakhir sampai akhir periode.
- `kpi_inputs`: nilai manual dan ubah skor beserta alasan; append-only.
- `kpi_results`: salinan hasil per revisi (target, aktual, data sumber, versi rumus, parameter, skor). Yang sudah diputuskan terkunci.

## Alur
Ditetapkan → hitung → ajukan (`in_review`) → Final, atau dikembalikan → hitung ulang (revisi baru) → ajukan.

- Ajukan hanya bila periode selesai, semua indikator lengkap, dan data sumber masih sama dengan perhitungan.
- Persetujuan ditolak bila data sumber berubah sejak diajukan; peninjau mengembalikannya.
- Pengaju, pengisi target, nilai manual, atau ubah skor, dan karyawan yang dinilai tidak dapat menyetujui.
- Tidak ada yang dapat mengelola penilaiannya sendiri.
- Koreksi sesudah Final: buka revisi dengan alasan; hasil Final lama tetap berlaku sampai revisi baru disetujui.
- Penetapan keliru dapat dibatalkan selama belum pernah Final.

## Rumus `kpi-1`
- Skor "makin tinggi makin baik" = aktual ÷ target × 100, dibatasi `kpi.score_cap` bila > 0.
- "Makin rendah makin baik", target nol, nilai negatif, data tidak ada, atau sumber belum final = **belum lengkap**. Hanya ubah skor beralasan yang mengisinya.
- Total = Σ(bobot × skor) ÷ 100. Satu indikator belum lengkap = total belum ada (bukan nol).

## Sumber data
| Sumber | Dihitung dari | Menunggu bila |
|---|---|---|
| Manual | isian Performance Admin | — |
| Jumlah, total, rata-rata laporan | laporan **disetujui** dari formulir yang dipilih | ada laporan menunggu review atau dikembalikan |
| Persentase kehadiran | (tepat waktu + terlambat) ÷ (itu + tanpa catatan + ditolak), tanpa hari cuti disetujui | catatan belum selesai atau perlu review, koreksi atau cuti menunggu |
| Persentase tepat waktu | tepat waktu ÷ (tepat waktu + terlambat) | sama |

## Akses
| Tindakan | Izin |
|---|---|
| Susun dan aktifkan template | `KPI.configure` scope perusahaan |
| Tetapkan, ubah target, batalkan | `KPI.assign` menurut scope |
| Isi manual, ubah skor, hitung, buka revisi | `KPI.calculate` |
| Ajukan | `KPI.submit` |
| Setujui atau kembalikan | `KPI.review` |
| Lihat | `KPI.view` menurut scope |
| Karyawan | milik sendiri: indikator, bobot, target. Aktual dan skor menunggu publikasi PER |

## Dipakai modul lain
PER: `KpiReader::final($employeeIds, 'YYYY-MM')` memberi hasil Final terakhir. Tidak ada jalur ke payroll.

## Belum dikerjakan
- Publikasi hasil ke karyawan, penilaian manual, feedback, sengketa (PER).
- Periode selain bulanan, prorata, ekspor, dasbor.
- Skenario uji bersamaan MySQL (ditunda ke gerbang Fase 3).

## Yang perlu dijalankan
```bash
php artisan migrate
php artisan db:seed      # permission, domain audit "kpi", workflow kpi.result
npm run build
```
