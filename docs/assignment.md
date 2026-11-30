# ASN: penempatan dan mutasi

Modul: `app/Modules/Assignment` (kode PRD `ASN`). Nilai yang belum diputuskan (DEC-01, DEC-02, DEC-08) ada di `docs/decisions.md`.

## Model
- `assignments`: employee, proyek, site, jabatan, supervisor opsional, kebijakan lokasi (`site` | `mobile`), tanggal mulai dan selesai (tanggal lokal site, inklusif), tautan ke penempatan asal bila hasil mutasi. Tidak dihapus.
- Status **dihitung** dari tanggal menurut zona site: `planned | active | ended`; hanya `cancelled` yang disimpan.
- `assignment_changes`: riwayat append-only.

## Aturan
- Syarat: employee Active, proyek Active dan mencakup periode, site Active dan tertaut ke proyek, jabatan aktif.
- Tumpang tindih periode ditolak (parameter `asn.allow_multi_assignment`, default mati). Nama proyek/site yang bentrok hanya disebut kepada yang boleh melihatnya.
- Tanggal mulai tidak mundur (`asn.backdate_max_days`, default 0).
- Proyek, site, dan jabatan hanya berubah lewat **mutasi**: penempatan asal berakhir sehari sebelum tanggal berlaku, penempatan baru dibuat untuk ID employee yang sama.
- Tanggal selesai dapat diubah dengan alasan, paling awal kemarin. Pada proyek yang tidak Aktif hanya boleh dipendekkan.
- Hanya penempatan terjadwal yang dapat dibatalkan. Membatalkan mutasi memulihkan penempatan asal bila masih sah; bila tidak, pengguna diberi tahu.
- Tanpa approval orang kedua.
- Melampaui kuota disahkan butuh izin `MAN.review` dan alasan (MAN).
- Perpanjangan hanya pada site Aktif; penempatan yang berjalan atau terjadwal menahan penonaktifan site.

## Memasukkan data penempatan lama (go-live)
Naikkan `asn.backdate_max_days` lewat Konfigurasi (disahkan orang kedua), masukkan data, lalu kembalikan ke 0. Proyek harus mencakup tanggal itu. Bila jabatan belum tercatat pada tanggal mulai, statusnya hari ini yang dipakai.

## Dipakai modul berikutnya
| Modul | Cara memakai |
|---|---|
| MAN (selesai) | pemenuhan memakai `->covering($tanggal)`; plafon kuota dipasang lewat `AssignmentIntegrations::registerCeiling` (lihat `docs/manpower.md`) |
| SHF, ATT, WRK, PAY | `PlacementReader::on($employeeId, $tanggalKerja)`; simpan id penempatan pada transaksi. SHF menolak jadwal tumpang tindih dan menahan perubahan penempatan yang masih punya jadwal terbit (`AssignmentIntegrations::registerPeriodGuard`, lihat `docs/shift.md`) |
| ATT | `location_mode = mobile` menggantikan geofence site untuk penempatan itu (TODO-DEC-02) |

Sudah terhubung: PRO (penghalang penutupan, pemendekan periode, lepas site), CLI (tenaga ditempatkan), EMP (nonaktif ditolak; tab riwayat; scope), ORG (jabatan dipakai), AUD, CFG.

## Akses
`ASN.view` dan `ASN.manage`. `ASN.review` ada di matriks role tetapi belum dipakai.

| Scope | Lihat | Kelola |
|---|---|---|
| company | semua | semua |
| proyek / site / wilayah | penempatan di dalamnya | tempatkan ke dan ubah yang di dalamnya |
| unit | penempatan employee unit itu | tidak bisa |

- Mutasi dan pembatalan mutasi butuh hak kelola atas **asal dan tujuan**.
- Penempatan baru: employee dicari lewat **nomor persis** (`EmployeeLookup`), hanya nama dan nomor yang tampil, dibatasi `asn.lookup_per_minute` (20) dan diaudit. Nomor berurutan, jadi pengguna ber-`ASN.manage` masih dapat menebak nomor; pembatasan dan audit adalah pengamannya.
- Scope proyek/site/wilayah pada data employee (`EMP.*`) berlaku selama penempatan **berjalan**. Tidak ada role bawaan yang terpengaruh. Perhatikan saat membuat role: `ASN.manage` bersama `EMP.view` berscope proyek memberi pemegangnya akses data employee yang ia tempatkan.

## UI
`/placements` (filter cari, klien, proyek, site, jabatan, status, berlaku pada tanggal, mulai sejak, selesai paling lambat), `/placements/create` (cari nomor → periksa konflik → simpan), `/placements/{id}` (rincian, penempatan terkait, mutasi, ubah tanggal selesai, batal, riwayat), tab **Riwayat penempatan** di detail karyawan.

## Belum dikerjakan
- Penempatan yang mulai hari ini tidak dapat dibatalkan; paling cepat diakhiri sebagai satu hari.
- Notifikasi ke karyawan dan tampilan di portal Employee.

## Yang perlu dijalankan di lokal
```bash
php artisan migrate
php artisan db:seed      # sinkron permission ASN.view dan domain audit "assignment"
npm run build            # atau npm run dev
```
Role yang sudah diaktifkan atau diubah manual tidak ditimpa seeder: tambahkan `ASN.view` / `ASN.manage` lewat halaman role.
