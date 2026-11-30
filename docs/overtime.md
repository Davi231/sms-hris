# OVT: lembur

Modul: `app/Modules/Overtime` (kode PRD `OVT`). Nilai yang belum diputuskan (DEC-02, DEC-04, DEC-08) ada di `docs/decisions.md`. Modul ini **hanya mencatat durasi**; upah lembur dihitung di PAY (DEC-04).

## Model
- `overtime_requests`: rencana (`planned_*`), realisasi (`actual_*`, `counted_minutes`, `excess_minutes`), dan verifikasi (`verified_minutes`) disimpan terpisah. Tidak dihapus.
- `overtime_exports`: batch ekspor payroll. Satu lembur paling banyak masuk satu batch.

## Alur
Diajukan (`in_review`) → disetujui / ditolak / dikembalikan → realisasi (`realized`) → verifikasi (`verified`) atau ditolak (`declined`, 0 menit) → diekspor (`exported`).

- Ditolak sebelum disimpan: bentrok lembur lain, hari cuti yang disetujui, tanggal lebih dari `ovt.backdate_max_days` hari lalu (3).
- Ditandai, tidak ditolak: tumpang tindih dengan shift, diajukan sesudah mulai.
- Pemilik lembur tidak menyetujui, memverifikasi, atau membatalkan lemburnya sendiri. Penyetuju rencana boleh memverifikasi realisasinya.
- Pengisi jam **manual** (mis. pemeriksa yang mengisi atas nama karyawan) tidak boleh memverifikasi isiannya sendiri; ia masih boleh menolaknya.

## Cara menghitung
- Jam lembur = waktu hadir **di luar jam shift**. Yang dihitung (`counted`) sebatas rencana; kelebihan yang menyambung dengan rencana dicatat terpisah (`excess`).
- Dari absensi bila mencakup lembur itu (isian manual diabaikan). Bila tidak, jam diisi sendiri dengan bukti. Bila hari itu ada absensi yang tidak mencakupnya, permintaan ditandai agar pemeriksa tahu.
- Verifikasi: `counted` ditambah kelebihan hanya bila pemeriksa mengisinya beserta alasan.
- Tanpa pembulatan dan tanpa batas jam menurut hukum.
- Versi jadwal yang dipakai dicatat di audit `overtime.realized` (`shift_entry_ids`).

## Pembatalan
Menunggu: ditarik pengaju. Disetujui, direalisasi, atau terverifikasi: dibatalkan pemegang `OVT.review` dengan alasan. Yang sudah diekspor tidak dapat dibatalkan; koreksinya lewat penyesuaian payroll (belum ada).

## Dipakai modul lain
| Modul | Cara |
|---|---|
| PAY | `OvertimeReader::verified($employeeIds, $dari, $sampai)`: hanya terverifikasi, dengan penanda sudah diekspor. CSV batch memuat `batch_id`, nomor, dan menit |

## Ekspor
`/overtime/export`: pilih rentang cut-off → pratinjau → buat batch. Halaman juga menampilkan yang belum selesai pada periode itu (PRD H.3) dan yang terverifikasi sebelumnya tetapi belum diekspor. Mengunduh batch lagi menghasilkan isi yang sama; batch hanya terlihat bila seluruh isinya ada dalam scope pengguna. Pembuatan dan unduhan diaudit.

## Akses
| Tindakan | Izin |
|---|---|
| Ajukan, lihat, realisasi, tarik milik sendiri | `OVT.submit` / `OVT.view` scope `own` |
| Lihat permintaan | `OVT.view` |
| Setujui rencana, realisasi atas nama, verifikasi, batalkan | `OVT.review` |
| Ekspor dan unduh batch | `OVT.export` |

Matriks awal: `OVT.review` hanya Site Supervisor; `OVT.export` Payroll Staff.

## UI
Employee: `/employee/overtime` (tab di Pengajuan). Management: `/overtime`, `/overtime/requests/{id}`, `/overtime/export` (tab Lembur di menu Waktu).

## Belum dikerjakan
- Upah lembur, pengali, dan batas jam (PAY, DEC-04).
- Periode payroll dan penguncian (PAY); rentang cut-off dipilih saat ekspor.
- Lembur yang ditugaskan atasan atau diajukan atas nama karyawan.
- Lebih dari satu batch per lembur, pembalikan batch.
- Pengingat realisasi atau verifikasi yang tertunda.

## Yang perlu dijalankan
```bash
php artisan migrate
php artisan db:seed      # permission, domain audit "overtime", workflow ovt.request
npm run build
```
Role yang sudah diaktifkan atau diubah manual tidak ditimpa seeder: tambahkan izin `OVT.*` lewat halaman role. PHP `upload_max_filesize` perlu minimal 6M untuk bukti 5 MB.
