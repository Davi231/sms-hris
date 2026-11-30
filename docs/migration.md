# Rencana migrasi data

Data client belum diterima, jadi belum ada migrasi yang dijalankan. Dokumen ini urutan dan syaratnya.

## Alat impor
| Data | Cara masuk saat ini |
|---|---|
| Karyawan | Impor CSV (`/people/employees/import`, pratinjau lalu terapkan) |
| Jadwal shift | Impor CSV (`/schedules/import`) |
| Absensi historis | Impor CSV (`/attendance/import`) |
| Parameter konfigurasi | Impor (`/settings/import`) |
| Organisasi, klien, proyek, site, kuota, penempatan | Entri manual lewat halaman; **belum ada impor** |
| Saldo cuti, struktur gaji, profil pajak, kepesertaan benefit, kontrak berjalan, tiket lama, aset, sertifikat, tarif jasa | Entri manual; **belum ada impor** |

Impor massal tambahan dibuat sesudah format data client diketahui.

## Urutan
1. Parameter dan keputusan DEC yang sudah dijawab.
2. Unit dan jabatan → klien → proyek, kuota → wilayah, site.
3. Karyawan (satu ID per orang; periksa duplikat NIK) → akun → penempatan.
4. Shift dan jadwal → absensi historis bila diperlukan.
5. Saldo cuti, struktur gaji, pajak, benefit.
6. Role dan penugasan (dua orang: pembuat dan peninjau).

## Rekonsiliasi (wajib sebelum go-live)
- Jumlah karyawan aktif per unit dan site sama dengan sumber (cek lewat `/reports`).
- Nol NIK ganda; setiap karyawan aktif punya unit, jabatan, dan penempatan atau alasan.
- Saldo cuti dan total gaji bulan contoh sama dengan sumber; parallel run payroll minimal satu periode (DEC-04).
- Setiap selisih dicatat beserta keputusan pemiliknya.

## Cutover dan pemulihan
Bekukan perubahan di sistem lama → cadangkan database dan berkas privat → impor → rekonsiliasi → tanda tangan client. Bila gagal: pulihkan cadangan dan tetap memakai sistem lama. Latih sekali di database terpisah sebelum hari cutover.

## Sebelum produksi
Jadwalkan `php artisan schedule:run` (tiap menit; termasuk `off:apply`, `trn:remind`, `hlp:escalate`, `rpt:prune`) dan pekerja antrean `queue:work` (ekspor laporan, notifikasi). `upload_max_filesize` minimal 6M. Isi `public/brand/` dengan logo resmi. Pastikan tidak ada akun uji (`uji.*`) maupun akun `DevAccountSeeder` (`*@sms-hris.test`) di database produksi, dan role diaktifkan lewat reviu dua orang.

### Akun dan data uji di dev
Akun dev: `php artisan db:seed --class=DevAccountSeeder` membuat satu akun per role (`superadmin`, `hr`, `payroll`, `karyawan`, dan seterusnya; daftar di `database/seeders/DevAccountSeeder.php`), password `123` (hanya di environment `local`/`testing`; di server lihat bagian server demo). Tidak ikut `db:seed` biasa.

Data dummy dev: `php artisan db:seed --class=DemoDataSeeder` (ikut menjalankan `DevAccountSeeder`) membuat klien, proyek, site, tujuh karyawan (`karyawan`..`karyawan7`, password `123`) dengan riwayat absensi sejak tanggal 1 bulan lalu, jadwal 30 hari ke depan, dan contoh data tiap menu. `DEMO_LAT=.. DEMO_LNG=..` di depan perintah memindahkan titik site. Dijalankan lagi hanya memperpanjang jadwal. Datanya tercatat di audit dan tidak dirancang untuk dihapus satu per satu; jangan dijalankan di database yang akan dipakai go-live.

### Server demo untuk client
Server online khusus uji dengan database terpisah yang **akan dibuang** (data demo tidak dapat dihapus satu per satu). Wajib HTTPS, karena tanpa itu lokasi absensi tidak tersedia. Di server (Docker, `docker-compose.prod.yml`), dari folder proyek:

```bash
git pull && bash scripts/demo-server.sh
```

Skrip membangun image, menjalankan migrasi, lalu `DemoDataSeeder`. Tanpa Docker: `php artisan migrate --force && php artisan db:seed --class=DemoDataSeeder --force`. Tidak perlu mengubah `.env`: password akun dibuat acak dan ditampilkan saat akun dibuat (`DEMO_PASSWORD` minimal 12 karakter bila ingin menentukan sendiri; yang lebih pendek diabaikan). Titik lokasi: `DEMO_LAT=.. DEMO_LNG=..` di depan perintah. Seeder menolak bila database sudah berisi akun, karyawan, atau klien asli. Menjalankan ulang hanya memperpanjang jadwal dan tidak mengganti password.

Di database demo, `superadmin` diberi **semua akses** termasuk gaji, pajak, rekening, dan tiket rahasia (permintaan pemilik proyek; instalasi biasa tetap tanpa hak itu).

### Penghalang go-live: satu Super Admin buntu
`rbac:bootstrap-admin` hanya membuat satu Super Admin. Penugasan role kritis (termasuk Super Admin kedua) harus disetujui orang lain pemegang `RBAC.approve`, yang hanya ada pada Super Admin; jadi tidak pernah dapat disetujui. Perlu jalur dua admin pertama sebelum go-live (belum dibuat, DEC-08).
