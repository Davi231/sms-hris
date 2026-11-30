# SHF: jadwal shift

Modul: `app/Modules/Shift` (kode PRD `SHF`). Nilai yang belum diputuskan (DEC-02, DEC-08) ada di `docs/decisions.md`.

## Model
- `shift_templates` + `shift_template_versions`: jam mulai/selesai (lokal "HH:MM"), istirahat, tanggal efektif. Selesai lebih awal dari mulai = lintas tengah malam. Template berlaku untuk semua site atau satu site; dinonaktifkan, tidak dihapus.
- `shift_entries`: satu karyawan, satu **tanggal kerja** (tanggal lokal site saat shift dimulai), berversi. Jenis `shift | off | none` (`none` = penarikan). Waktu disimpan UTC. Status `draft | in_review | published | superseded | discarded`.
- `shift_patterns` + `shift_pattern_days`: siklus rotasi. `shift_calendar_exceptions`: tanggal pengecualian.
- `shift_publications`, `shift_corrections`.

Versi `published` dan `superseded` tidak dapat diubah atau dihapus (hanya `published` → `superseded`). Indeks unik menjamin paling banyak satu draf dan satu versi terbit per karyawan per tanggal.

## Alur
Draf → periksa → **terbit** (`PublishShifts`, `SHF.publish`) → revisi = draf versi baru → terbit menggantikan versi lama. Karyawan hanya melihat versi terbit dan mendapat notifikasi.

- Baris yang bermasalah (tanpa penempatan, site tidak menerima jadwal, tumpang tindih) tetap draf; sisanya terbit.
- Draf yang berubah sejak preview menolak publikasi.
- Tanggal yang sudah lewat tidak diterbitkan langsung: `SubmitShiftCorrection` → approval `shf.correction` (`SHF.review`, bukan pengaju) → terbit. Ditolak = dibuang; dikembalikan = draf lagi. Saat disetujui aturan diperiksa ulang.
- Jadwal massal dan pola (`BulkPlanner`, `ApplyShiftBulk`) menulis draf per orang sekali jalan; anggota baru perlu diterapkan lagi. Peringkat: individu/impor > massal > pola. Tanggal pengecualian menjadi libur (dapat dimatikan).
- Impor CSV: `employee_number, work_date, template_code[, note]`; pemisah koma atau titik koma; `OFF` = libur; hasilnya draf.

## Penempatan (ASN-003)
Penempatan tidak dapat dipendekkan, dimutasi, atau dibatalkan selama ada jadwal terbit atau menunggu persetujuan sesudah hari terakhirnya yang baru. Tarik jadwalnya (jenis `none`, bisa massal) lalu terbitkan. Draf yang tertinggal tidak menghalangi; publikasinya diblokir.

## Dipakai modul berikutnya
| Modul | Cara memakai |
|---|---|
| ATT (selesai) | jadwal terbit lewat `ShiftReader`; catatan absensi menyimpan `id` versi jadwal (lihat `docs/attendance.md`) |
| LEV (selesai) | hari dihitung dari jadwal terbit dan tanggal libur; cuti hanya menandai jadwal (lihat `docs/leave.md`) |
| OVT (selesai) | jadwal terbit lewat `ShiftReader`; `id` versi yang dipakai dicatat di audit realisasi (lihat `docs/overtime.md`) |
| PAY | simpan `id` versi jadwal pada transaksi |
| NTF | sumber pengingat `shf.shift` (acuan 24 jam sebelum mulai); **mati** sampai aturan pengingat dibuat |

## Akses
| Tindakan | Izin |
|---|---|
| Lihat | `SHF.view` (karyawan: scope `own`, hanya portal Employee) |
| Susun draf, jadwal massal, ajukan koreksi | `SHF.manage`, `SHF.edit`, atau `SHF.correct` |
| Template, pola, libur | `SHF.configure` atau `SHF.manage` (semua site: scope company) |
| Impor | `SHF.import` atau `SHF.manage` |
| Terbit | `SHF.publish` (matriks: hanya Attendance Admin) |
| Setujui koreksi | `SHF.review` |

Scope: company, proyek, site, wilayah. Scope unit dan bawahan tidak memberi akses jadwal (default deny).

## UI
`/schedules` (grid karyawan × tanggal, filter site/proyek/jabatan/unit), `/schedules/entry`, `/schedules/bulk`, `/schedules/publish`, `/schedules/corrections/{id}`, `/schedules/templates`, `/schedules/patterns`, `/schedules/import`; portal Employee `/employee/schedules` (14 hari).

## Belum dikerjakan
- Absensi, keterlambatan, cuti, lembur, payroll.
- Lebih dari satu shift per karyawan per tanggal (split shift).
- Libur nasional bawaan, impor `.xlsx`, ekspor jadwal (`SHF.download` belum dipakai).
- Persetujuan koreksi menampilkan ringkasan; rinciannya dibuka lewat tab Publikasi.

## Yang perlu dijalankan di lokal
```bash
php artisan migrate
php artisan db:seed      # sinkron permission SHF.view, domain audit "shift", workflow shf.correction
npm run build            # atau npm run dev
```
Role yang sudah diaktifkan atau diubah manual tidak ditimpa seeder: tambahkan izin `SHF.*` lewat halaman role.
