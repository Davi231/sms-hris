# SITE: lokasi kerja

Modul: `app/Modules/Site` (kode PRD `SITE`). Nilai yang belum diputuskan (DEC-01, DEC-02, DEC-08) ada di `docs/decisions.md`.

## Model
- `regions`: master wilayah, acuan scope `region`; dinonaktifkan, tidak dihapus; awalnya kosong.
- `sites`: kode unik (tidak berubah), nama, alamat, zona waktu (WIB/WITA/WIT), wilayah opsional, PIC internal; status `draft | active | inactive`. Tidak ada rute DELETE.
- `site_geofences`: kebijakan lokasi per tanggal berlaku (tanggal lokal site). Mode `fixed` (koordinat + radius) atau `mobile` (tanpa geofence).
- `site_changes`: riwayat append-only.

## Alur
Draft → `ActivateSite` (PIC aktif, kebijakan lokasi berlaku hari ini, alasan) → Active → `DeactivateSite` (alasan) → Inactive. Tanpa approval orang kedua dan tanpa aktivasi ulang.

- Penonaktifan ditolak selama ada penempatan yang berjalan atau terjadwal di site (`SiteIntegrations::registerOpenUsage`, diisi ASN). Pesannya tidak menyebut siapa atau berapa.
- Setelah nonaktif: tidak dapat ditautkan ke proyek, tidak menerima penempatan atau perpanjangan, dan kuota hanya boleh disimpan atau disahkan bernilai 0.
- Tab Proyek dan angka pada dialog penonaktifan hanya memuat proyek dalam akses `PRO.view` pengguna.

- Site Draf: semua isian kecuali kode; kebijakan lokasi diperbaiki di tempat.
- Site Aktif: zona waktu terkunci; `PublishGeofence` wajib beralasan, berlaku paling cepat hari ini, dan menutup versi sebelumnya sehari sebelumnya. Versi terjadwal yang belum berlaku digantikan (nilai lamanya tercatat di riwayat).
- UAT-SITE: mengubah radius hari ini tidak mengubah versi yang berlaku kemarin.

## Dipakai modul berikutnya
| Modul | Cara memakai |
|---|---|
| SHF (selesai) | `SiteGate::assertCanReceiveSchedules($site, $tanggalKerja)` saat menyusun dan menerbitkan jadwal |
| ATT (selesai) | `GeofenceReader::on($siteId, $tanggalKerja)`; id baris disimpan pada kejadian absensi (lihat `docs/attendance.md`) |
| ASN (selesai) | kebijakan lokasi per penempatan (`location_mode`: ikuti site atau mobile), melengkapi SITE-003 |
| Modul lain | akses satu site: `SiteAccess::subject($user, $site, $permission)`; daftar: `SiteScope::apply()` |

Sudah terhubung: PRO (direktori site, foreign key, filter daftar proyek), CLI (scope wilayah klien), CFG (batas radius), AUD.

## Akses
`SITE.view` (lihat) dan `SITE.manage` (buat, ubah, lokasi, aktivasi, nonaktif, wilayah). `SITE.review` ada di matriks role tetapi belum dipakai.

| Scope | Lihat | Ubah |
|---|---|---|
| company | semua | semua, termasuk wilayah |
| wilayah | site di wilayah itu | site di wilayah itu; membuat site di wilayah itu |
| site | site itu | site itu |
| proyek | site yang tertaut aktif | hanya bila **semua** proyek pemakai site ada dalam scope |

- Model `Site` tanpa konteks tidak memberi hak scope proyek (default deny); gunakan `SiteAccess`.
- Menautkan site ke proyek butuh `SITE.view`/`SITE.manage` berscope company, wilayah, atau site. Scope proyek tidak cukup.
- Memindahkan site ke wilayah lain butuh hak atas wilayah tujuan.

## UI
`/sites` (filter cari, wilayah, zona waktu, mode, status), `/sites/{id}` (tab Profil, Lokasi, Proyek, Riwayat), `/sites/regions`. Preview lokasi berupa gambar skema; tombol "Buka di peta" membuka OpenStreetMap.

## Belum dikerjakan
- Daftar proyek belum mengikuti scope wilayah (hanya daftar klien).
- Peta interaktif (penyedia peta belum dipilih).

## Yang perlu dijalankan di lokal
```bash
php artisan migrate
php artisan db:seed      # sinkron permission SITE.view dan domain audit "site"
npm run build            # atau npm run dev
```
Role yang sudah diaktifkan atau diubah manual tidak ditimpa seeder: tambahkan `SITE.view` / `SITE.manage` lewat halaman role. Pengguna yang selama ini menautkan site ke proyek sekarang juga butuh akses site (lihat tabel di atas).
