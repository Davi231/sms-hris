# LEV: cuti dan izin

Modul: `app/Modules/Leave` (kode PRD `LEV`). Nilai yang belum diputuskan (DEC-02, DEC-08) ada di `docs/decisions.md`. **Tidak ada jenis cuti atau kuota bawaan.**

## Model
- `leave_types`: kode, nama, memakai saldo, wajib lampiran, dibayar. Dinonaktifkan, tidak dihapus.
- `leave_balances` (karyawan, jenis, periode; tidak bertumpang tindih) + `leave_balance_entries` (buku mutasi append-only: `grant | adjust | reserve | release | use | restore`). Tersedia = hak - menunggu - terpakai.
- `leave_requests` + `leave_request_days` (tanggal yang dihitung, per versi). Kunci unik mencegah dua cuti pada tanggal yang sama.

## Alur
Ajukan (saldo dicadangkan) → `in_review` → disetujui (cadangan menjadi terpakai) / ditolak / dikembalikan (saldo kembali; yang dikembalikan dapat diperbaiki dan dikirim ulang).

- Hari dihitung: semua tanggal dalam rentang kecuali yang terjadwal libur dan tanggal libur kalender; dihitung saat diajukan.
- Ditolak sebelum disimpan: bentrok cuti lain, hari sudah berabsensi, saldo kurang atau tidak mencakup seluruh rentang, lampiran kurang.
- Karyawan tidak boleh mengajukan mundur (`lev.backdate_max_days = 0`); HR (`LEV.create`) boleh mencatat tanggal lewat.
- Menunggu: ditarik pengaju. Disetujui: dibatalkan oleh pemegang `LEV.review` yang bukan pemilik cuti, dengan alasan; saldo kembali.
- Pemilik cuti tidak memutuskan cutinya sendiri.

## Dipakai modul lain
| Modul | Cara |
|---|---|
| ATT (terhubung) | `AttendanceIntegrations::registerLeave`: clock in, koreksi, dan impor ditolak pada hari cuti; rekap menandai "cuti" pada hari berjadwal |
| SHF (terhubung) | tanda "Cuti" pada grid jadwal dan jadwal karyawan; jadwal tidak diubah |
| PAY | `LeaveReader::approved($employeeIds, $dari, $sampai)`: hanya yang disetujui, dengan kode jenis dan penanda dibayar |

## Akses
| Tindakan | Izin |
|---|---|
| Ajukan, lihat, tarik milik sendiri | `LEV.submit` / `LEV.view` scope `own` |
| Lihat permintaan, saldo, kalender, rekap | `LEV.view` |
| Jenis cuti (scope company) | `LEV.create` / `LEV.update` |
| Beri dan sesuaikan saldo | `LEV.update` (tidak untuk diri sendiri) |
| Catat atas nama karyawan | `LEV.create` |
| Setujui, batalkan yang disetujui | `LEV.review` |

Scope: company, unit (HR), proyek, site, wilayah. Scope bawahan belum berlaku.

## UI
Employee: `/employee/leave`. Management: `/leave`, `/leave/requests/{id}`, `/leave/create`, `/leave/calendar`, `/leave/balances`, `/leave/types`, `/leave/recap`.

## Belum dikerjakan
- Akrual otomatis, sisa saldo dibawa ke periode berikutnya, hangus saldo.
- Cuti setengah hari atau per jam.
- Hari cuti pada tanggal tanpa jadwal tidak muncul di rekap absensi (muncul di kalender dan rekap cuti).
- Impor saldo dan ekspor rekap.

## Yang perlu dijalankan
```bash
php artisan migrate
php artisan db:seed      # permission LEV.view, domain audit "leave", workflow lev.request
npm run build
```
Role yang sudah diaktifkan atau diubah manual tidak ditimpa seeder: tambahkan izin `LEV.*` lewat halaman role.
