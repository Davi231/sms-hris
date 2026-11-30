# CAR: portal karier

Modul: `app/Modules/Career` (kode PRD `CAR`). Nilai sementara (DEC-05) ada di `docs/decisions.md`.

## Halaman
| Rute | Siapa |
|---|---|
| `/careers`, `/careers/{id}` | publik: cari, saring (posisi, lokasi, layanan), rincian |
| `/career/profile` | pelamar: profil dan persetujuan privasi |
| `/careers/{id}/apply` | pelamar: kirim lamaran dengan CV |
| `/career/applications` | pelamar: daftar, rincian, tarik lamaran, unduh CV sendiri |

Daftar lamaran masuk (tanpa CV) tampil di halaman lowongan untuk pemegang `CAR.view`.

## Aturan
- Pendaftaran tanpa verifikasi email (keputusan 2026-11-25).
- Persetujuan privasi berversi (`car.consent_version`); naikkan bila teksnya berubah.
- CV PDF atau DOCX maks. `car.cv_max_kb`, diperiksa isinya dan dipindai, disimpan privat di disk `career`; tidak dihapus otomatis.
- Satu lamaran aktif per pelamar per lowongan; nomor referensi `APP-yymm-XXXXXX`; lowongan tutup menolak lamaran.
- Status publik: Diterima, Diproses, Selesai, Ditarik. Baru "Diterima" dan "Ditarik" yang dipakai sampai ATS dibuat.
- Data pelamar tidak memuat NIK, rekening, atau foto.

## Akses
Pelamar hanya melihat miliknya (`CAR.view`, `CAR.apply`, `CAR.track` scope `own`); milik orang lain 404. Unduhan CV lewat tautan bertanda tangan dan diaudit.

## Belum dikerjakan
Jadwal seleksi (ATS), retensi dan penghapusan data pelamar, halaman "Tentang Kami" dan "Bantuan".

## Yang perlu dijalankan
```bash
php artisan migrate
php artisan db:seed
npm run build
```
Role Applicant harus aktif agar pendaftar mendapat akses melamar.
